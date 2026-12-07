<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Forecast;
use App\Entity\Station;
use App\Enum\WeatherCondition;
use App\Repository\ForecastRepository;
use App\Repository\StationRepository;

/**
 * Pogoda dla dowolnego punktu (miejscowości) liczona z najbliższych stacji (SRS 3.3):
 *  - WF-10: do 3 najbliższych aktywnych stacji w promieniu 150 km,
 *  - WF-11: średnia ważona, waga = 1 / odległość².
 *
 * Ta sama reguła jest zaimplementowana w assets/controllers/map_controller.js
 * (kolorowanie mapy i kliknięcie w punkt) — przy zmianie trzeba zmienić oba miejsca.
 */
final class WeatherInterpolator
{
    public const MAX_STATIONS = 3;
    public const RADIUS_KM = 150.0;
    /** Poniżej tej odległości traktujemy punkt jak samą stację (unikamy dzielenia przez 0). */
    private const SAME_POINT_KM = 0.5;

    public function __construct(
        private readonly StationRepository $stations,
        private readonly ForecastRepository $forecasts,
    ) {
    }

    /**
     * @param list<Station>|null $active  aktywne stacje (przy wielu miejscowościach naraz pobieramy je raz)
     *
     * @return list<array{station: Station, distanceKm: float, weight: float}>
     */
    public function nearestStations(float $lat, float $lng, ?array $active = null): array
    {
        $candidates = [];
        foreach ($active ?? $this->stations->findAllActive() as $station) {
            $d = self::distanceKm($lat, $lng, $station->getLatitude(), $station->getLongitude());
            if ($d <= self::RADIUS_KM) {
                $candidates[] = ['station' => $station, 'distanceKm' => $d];
            }
        }

        usort($candidates, static fn (array $a, array $b): int => $a['distanceKm'] <=> $b['distanceKm']);
        $candidates = array_slice($candidates, 0, self::MAX_STATIONS);

        if ($candidates === []) {
            return [];
        }

        if ($candidates[0]['distanceKm'] < self::SAME_POINT_KM) {
            return [['station' => $candidates[0]['station'], 'distanceKm' => $candidates[0]['distanceKm'], 'weight' => 1.0]];
        }

        $raw = array_map(static fn (array $c): float => 1 / ($c['distanceKm'] ** 2), $candidates);
        $sum = array_sum($raw);

        $result = [];
        foreach ($candidates as $i => $c) {
            $result[] = ['station' => $c['station'], 'distanceKm' => $c['distanceKm'], 'weight' => $raw[$i] / $sum];
        }

        return $result;
    }

    /**
     * Prognoza co 3 h dla punktu, od bieżącego kroku do końca danych.
     *
     * @param list<array{station: Station, distanceKm: float, weight: float}> $nearest
     *
     * @return list<array{at: \DateTimeImmutable, temperature: float, feelsLike: float, humidity: int, pressure: int, windSpeed: float, precipitation: float, condition: WeatherCondition, sources: list<string>}>
     */
    public function forecastFor(array $nearest, ?\DateTimeImmutable $now = null): array
    {
        if ($nearest === []) {
            return [];
        }

        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $from = $now->modify('-3 hours');
        $to = $now->modify('+6 days');

        $weights = [];
        foreach ($nearest as $n) {
            $weights[$n['station']->getId()] = $n['weight'];
        }

        /** @var array<int, list<Forecast>> $byTime */
        $byTime = [];
        foreach ($this->forecasts->findUpcomingForStations(array_column($nearest, 'station'), $from, $to) as $forecast) {
            $byTime[$forecast->getForecastAt()->getTimestamp()][] = $forecast;
        }
        ksort($byTime);

        $steps = [];
        foreach ($byTime as $timestamp => $rows) {
            if (($step = self::combine($rows, $weights)) !== null) {
                $steps[] = ['at' => new \DateTimeImmutable('@'.$timestamp)] + $step;
            }
        }

        // Pierwszy krok = ten, który obejmuje "teraz" (prognozy są co 3 h).
        $nowTs = $now->getTimestamp();
        while (count($steps) > 1 && $steps[1]['at']->getTimestamp() <= $nowTs) {
            array_shift($steps);
        }

        return $steps;
    }

    /**
     * Jeden krok prognozy dla punktu: średnia ważona prognoz stacji z tej samej godziny (WF-11).
     *
     * @param list<Forecast>     $rows
     * @param array<int, float>  $weights  id stacji => waga
     *
     * @return array{temperature: float, feelsLike: float, humidity: int, pressure: int, windSpeed: float, precipitation: float, condition: WeatherCondition, sources: list<string>}|null
     */
    public static function combine(array $rows, array $weights): ?array
    {
        $wSum = 0.0;
        $acc = ['temperature' => 0.0, 'feelsLike' => 0.0, 'humidity' => 0.0, 'pressure' => 0.0, 'windSpeed' => 0.0, 'precipitation' => 0.0];
        $best = null;
        $bestW = -1.0;
        $sources = [];

        foreach ($rows as $f) {
            $w = $weights[$f->getStation()->getId()] ?? 0.0;
            $wSum += $w;
            $acc['temperature'] += $f->getTemperature() * $w;
            $acc['feelsLike'] += $f->getFeelsLike() * $w;
            $acc['humidity'] += $f->getHumidity() * $w;
            $acc['pressure'] += $f->getPressure() * $w;
            $acc['windSpeed'] += $f->getWindSpeed() * $w;
            $acc['precipitation'] += $f->getPrecipitation() * $w;
            $sources[$f->getSource()->value] = true;
            if ($w > $bestW) {
                $bestW = $w;
                $best = $f;
            }
        }

        if ($wSum <= 0 || $best === null) {
            return null;
        }

        // Brak danych z części stacji w danym kroku → normalizujemy wagi do tych, które są.
        return [
            'temperature' => round($acc['temperature'] / $wSum, 1),
            'feelsLike' => round($acc['feelsLike'] / $wSum, 1),
            'humidity' => (int) round($acc['humidity'] / $wSum),
            'pressure' => (int) round($acc['pressure'] / $wSum),
            'windSpeed' => round($acc['windSpeed'] / $wSum, 1),
            'precipitation' => round($acc['precipitation'] / $wSum, 1),
            // Stanu nieba nie da się uśrednić — bierzemy go z najbliższej (najcięższej) stacji.
            'condition' => $best->getCondition(),
            'sources' => array_keys($sources),
        ];
    }

    /**
     * Prognoza dzienna (WF-07): min/max temperatury, suma opadów, najczęstszy stan nieba.
     *
     * @param list<array{at: \DateTimeImmutable, temperature: float, precipitation: float, windSpeed: float, condition: WeatherCondition}> $steps
     *
     * @return list<array{date: \DateTimeImmutable, min: float, max: float, precipitation: float, windMax: float, condition: WeatherCondition}>
     */
    public function daily(array $steps, string $timezone): array
    {
        $tz = new \DateTimeZone($timezone);
        $days = [];

        foreach ($steps as $s) {
            $local = $s['at']->setTimezone($tz);
            $key = $local->format('Y-m-d');
            $days[$key] ??= ['date' => $local->setTime(12, 0), 'temps' => [], 'precipitation' => 0.0, 'windMax' => 0.0, 'conditions' => []];
            $days[$key]['temps'][] = $s['temperature'];
            $days[$key]['precipitation'] += $s['precipitation'];
            $days[$key]['windMax'] = max($days[$key]['windMax'], $s['windSpeed']);
            $days[$key]['conditions'][$s['condition']->value] = ($days[$key]['conditions'][$s['condition']->value] ?? 0) + 1;
        }

        $result = [];
        foreach ($days as $d) {
            arsort($d['conditions']);
            $result[] = [
                'date' => $d['date'],
                'min' => min($d['temps']),
                'max' => max($d['temps']),
                'precipitation' => round($d['precipitation'], 1),
                'windMax' => $d['windMax'],
                'condition' => WeatherCondition::from((string) array_key_first($d['conditions'])),
            ];
        }

        return $result;
    }

    public static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = M_PI / 180;
        $a = sin(($lat2 - $lat1) * $r / 2) ** 2
            + cos($lat1 * $r) * cos($lat2 * $r) * sin(($lng2 - $lng1) * $r / 2) ** 2;

        return 2 * 6371 * asin(min(1.0, sqrt($a)));
    }
}
