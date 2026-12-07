<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\City;
use App\Enum\Country;
use App\Enum\WeatherCondition;
use App\Repository\CityRepository;
use App\Repository\ForecastRepository;
use App\Repository\StationRepository;

/**
 * Ranking „Gdzie dziś wygrzać skorupę?” (WF-19, WF-20): 10 miejscowości z wybranego kraju i dnia.
 *  - warm: najwyższa temperatura w ciągu dnia,
 *  - sun:  godziny bezchmurnego nieba między 6:00 a 18:00 (każdy krok prognozy = 3 h); remis → cieplej,
 *  - wind: najniższa średnia prędkość wiatru w ciągu dnia.
 * Pogoda miejscowości liczona tak samo jak w okienku miasta (WeatherInterpolator, SRS 3.3).
 */
final class RankingService
{
    public const METRICS = ['warm', 'sun', 'wind'];
    public const DAYS = 5;
    private const LIMIT = 10;

    public function __construct(
        private readonly CityRepository $cities,
        private readonly StationRepository $stations,
        private readonly ForecastRepository $forecasts,
        private readonly WeatherInterpolator $interpolator,
    ) {
    }

    /**
     * @return list<array{city: City, maxTemp: float, avgWind: float, sunHours: int, condition: WeatherCondition}>
     */
    public function top(string $metric, Country $country, int $day): array
    {
        $tz = new \DateTimeZone($country->timezone());
        $from = (new \DateTimeImmutable('today', $tz))->modify("+{$day} days");
        $to = $from->modify('+1 day');

        $active = $this->stations->findAllActive();

        // Wszystkie prognozy dnia pobieramy jednym zapytaniem: [czas][] = Forecast
        $byTime = [];
        foreach ($this->forecasts->findUpcomingForStations($active, $from, $to->modify('-1 second')) as $f) {
            $byTime[$f->getForecastAt()->getTimestamp()][] = $f;
        }
        ksort($byTime);

        $rows = [];
        foreach ($this->cities->findBy(['country' => $country]) as $city) {
            $weights = [];
            foreach ($this->interpolator->nearestStations($city->getLatitude(), $city->getLongitude(), $active) as $n) {
                $weights[$n['station']->getId()] = $n['weight'];
            }
            if ($weights === []) {
                continue;
            }

            $temps = $winds = $conditions = [];
            $sunHours = 0;
            foreach ($byTime as $ts => $forecasts) {
                $step = WeatherInterpolator::combine($forecasts, $weights);
                if ($step === null) {
                    continue;
                }
                $temps[] = $step['temperature'];
                $winds[] = $step['windSpeed'];
                $conditions[$step['condition']->value] = ($conditions[$step['condition']->value] ?? 0) + 1;
                $hour = (int) (new \DateTimeImmutable('@'.$ts))->setTimezone($tz)->format('G');
                if ($hour >= 6 && $hour < 18 && $step['condition'] === WeatherCondition::CLEAR) {
                    $sunHours += 3;
                }
            }
            if ($temps === []) {
                continue;
            }

            arsort($conditions);
            $rows[] = [
                'city' => $city,
                'maxTemp' => max($temps),
                'avgWind' => array_sum($winds) / \count($winds),
                'sunHours' => $sunHours,
                'condition' => WeatherCondition::from((string) array_key_first($conditions)),
            ];
        }

        usort($rows, match ($metric) {
            'sun' => static fn ($a, $b) => [$b['sunHours'], $b['maxTemp']] <=> [$a['sunHours'], $a['maxTemp']],
            'wind' => static fn ($a, $b) => $a['avgWind'] <=> $b['avgWind'],
            default => static fn ($a, $b) => $b['maxTemp'] <=> $a['maxTemp'],
        });

        return \array_slice($rows, 0, self::LIMIT);
    }
}
