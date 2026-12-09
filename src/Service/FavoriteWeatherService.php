<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\City;
use App\Entity\Forecast;
use App\Entity\Station;
use App\Entity\User;
use App\Enum\WeatherCondition;
use App\Repository\ForecastRepository;
use App\Repository\StationRepository;

/**
 * Wylicza aktualna pogode dla ulubionych miejscowosci uzytkownika jednym zestawem zapytan.
 */
final class FavoriteWeatherService
{
    public const MAX_FAVORITES = 10;

    public function __construct(
        private readonly StationRepository $stations,
        private readonly ForecastRepository $forecasts,
        private readonly WeatherInterpolator $interpolator,
    ) {
    }

    /**
     * @return list<array{city: City, current: ?array{temperature: float, condition: WeatherCondition}}>
     */
    public function summariesFor(User $user, string $locale): array
    {
        $cities = $user->getFavoriteCities()->toArray();
        if ($cities === []) {
            return [];
        }

        usort($cities, static fn (City $a, City $b): int => strcmp(
            mb_strtolower($a->getName($locale)),
            mb_strtolower($b->getName($locale)),
        ));

        $activeStations = $this->stations->findAllActive();
        /** @var array<int, list<array{station: Station, distanceKm: float, weight: float}>> $nearestByCity */
        $nearestByCity = [];
        /** @var array<int, Station> $neededStations */
        $neededStations = [];

        foreach ($cities as $city) {
            $nearest = $this->interpolator->nearestStations($city->getLatitude(), $city->getLongitude(), $activeStations);
            $nearestByCity[$city->getId()] = $nearest;
            foreach ($nearest as $n) {
                $neededStations[$n['station']->getId()] = $n['station'];
            }
        }

        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $nowTs = $now->getTimestamp();

        /** @var array<int, array<int, Forecast>> $byTimeAndStation */
        $byTimeAndStation = [];
        if ($neededStations !== []) {
            $rows = $this->forecasts->findUpcomingForStations(
                array_values($neededStations),
                $now->modify('-3 hours'),
                $now->modify('+9 hours'),
            );
            foreach ($rows as $forecast) {
                $ts = $forecast->getForecastAt()->getTimestamp();
                $byTimeAndStation[$ts][$forecast->getStation()->getId()] = $forecast;
            }
            ksort($byTimeAndStation);
        }

        $result = [];
        foreach ($cities as $city) {
            $nearest = $nearestByCity[$city->getId()] ?? [];
            $weights = [];
            foreach ($nearest as $n) {
                $weights[$n['station']->getId()] = $n['weight'];
            }

            $steps = [];
            foreach ($byTimeAndStation as $ts => $stationMap) {
                $cityRows = [];
                foreach ($weights as $sid => $_w) {
                    if (isset($stationMap[$sid])) {
                        $cityRows[] = $stationMap[$sid];
                    }
                }
                if ($cityRows !== [] && ($combined = WeatherInterpolator::combine($cityRows, $weights)) !== null) {
                    $steps[] = ['ts' => $ts, 'temperature' => $combined['temperature'], 'condition' => $combined['condition']];
                }
            }

            while (\count($steps) > 1 && $steps[1]['ts'] <= $nowTs) {
                array_shift($steps);
            }

            $current = $steps[0] ?? null;
            $result[] = [
                'city' => $city,
                'current' => $current !== null ? [
                    'temperature' => $current['temperature'],
                    'condition' => $current['condition'],
                ] : null,
            ];
        }

        return $result;
    }
}
