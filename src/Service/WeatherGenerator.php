<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Forecast;
use App\Entity\Station;
use App\Enum\Country;
use App\Enum\ForecastSource;
use App\Enum\WeatherCondition;
use App\Repository\ForecastRepository;
use App\Repository\StationRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Generator losowej, ale realistycznej pogody (SRS 3.11, WF-43, WF-44).
 *
 * Uzupełnia BRAKUJĄCE kroki prognozy (co 3 h, 5 dni do przodu) dla stacji — np. gdy OpenWeatherMap nie odpowiada
 * albo nie ma klucza API. Nigdy nie nadpisuje danych z API ani prognoz zmienionych / zablokowanych przez administratora.
 * Wygenerowane prognozy mają źródło „generated” — w aplikacji są wyraźnie oznaczone (WNF-12).
 *
 * Realizm:
 *  - średnia temperatura zależy od szerokości geograficznej i pory roku,
 *  - cykl dobowy: najcieplej ok. 14:00, najchłodniej ok. 5:00 czasu lokalnego,
 *  - pogoda zmienia się płynnie (fronty atmosferyczne), a nie skacze losowo,
 *  - śnieg tylko przy temperaturze ≤ 1 °C, burze tylko przy cieple i dużych opadach,
 *  - mgła nocą przy dużej wilgotności i słabym wietrze.
 * Wartości są deterministyczne dla (stacja, godzina) — kolejne uruchomienie daje tę samą pogodę.
 */
final class WeatherGenerator
{
    public const STEP_HOURS = 3;
    public const DAYS = 5;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly StationRepository $stations,
        private readonly ForecastRepository $forecasts,
    ) {
    }

    /**
     * @param list<Station>|null $stations null = wszystkie aktywne stacje
     *
     * @return array{stations: int, created: int, replaced: int}
     */
    public function fillMissing(?array $stations = null, bool $replaceGenerated = false, ?\DateTimeImmutable $now = null): array
    {
        $stations ??= $this->stations->findAllActive();
        $utc = new \DateTimeZone('UTC');
        $now ??= new \DateTimeImmutable('now', $utc);

        // Pierwszy krok: najbliższa pełna godzina podzielna przez 3 (00, 03, 06… UTC — jak w OpenWeatherMap).
        $start = $now->setTime((int) (floor((int) $now->format('G') / self::STEP_HOURS) * self::STEP_HOURS), 0);
        $steps = (int) (self::DAYS * 24 / self::STEP_HOURS);
        $end = $start->modify(sprintf('+%d hours', $steps * self::STEP_HOURS));

        $summary = ['stations' => 0, 'created' => 0, 'replaced' => 0];

        foreach ($stations as $station) {
            $existing = $this->forecasts->findByStationInRangeIndexedByTimestamp($station, $start, $end);
            $touched = false;

            for ($i = 0; $i <= $steps; ++$i) {
                $at = $start->modify(sprintf('+%d hours', $i * self::STEP_HOURS));
                $forecast = $existing[$at->getTimestamp()] ?? null;

                if ($forecast !== null) {
                    // Dane z API i ręczne / zablokowane zostają nietknięte.
                    if (!$replaceGenerated || $forecast->isLocked() || $forecast->getSource() !== ForecastSource::GENERATED) {
                        continue;
                    }
                    ++$summary['replaced'];
                } else {
                    $forecast = new Forecast($station, $at);
                    $this->em->persist($forecast);
                    ++$summary['created'];
                }

                $this->apply($forecast, $this->generate($station, $at));
                $touched = true;
            }

            if ($touched) {
                ++$summary['stations'];
            }
        }

        $this->em->flush();

        return $summary;
    }

    /**
     * Pogoda dla stacji w danej chwili (UTC).
     *
     * @return array{temperature: float, feelsLike: float, humidity: int, pressure: int, windSpeed: float, precipitation: float, condition: WeatherCondition}
     */
    public function generate(Station $station, \DateTimeImmutable $at): array
    {
        $lat = $station->getLatitude();
        $lng = $station->getLongitude();
        $seed = crc32($station->getCode()) % 1000;
        $t = $at->getTimestamp() / 3600; // godziny od epoki — „czas” do płynnych zmian

        // --- temperatura: klimat (szerokość + pora roku) + front + cykl dobowy + drobny szum
        $doy = (int) $at->format('z');
        $annualMean = 19.0 - 0.55 * ($lat - 35.0);      // Ateny ≈ 17 °C, Warszawa ≈ 10 °C
        $amplitude = 7.0 + 0.35 * ($lat - 35.0);         // Grecja łagodniej, Polska ostrzej
        $season = cos(2 * M_PI * ($doy - 200) / 365);    // max pod koniec lipca
        $climate = $annualMean + $amplitude * $season;

        $front = 3.5 * sin($t / 41.0 + $seed) + 2.0 * sin($t / 17.0 + $seed * 1.7);

        $local = $at->setTimezone(new \DateTimeZone($station->getCountry()->timezone()));
        $hour = (int) $local->format('G') + (int) $local->format('i') / 60;
        $diurnal = 4.0 * cos(2 * M_PI * ($hour - 14) / 24); // najcieplej ok. 14:00, najchłodniej nad ranem

        $temperature = $climate + $front + $diurnal + $this->noise($seed, $t, 0.8);

        // --- wilgotność: wyższa nocą i przy „mokrym” froncie
        $wetness = 0.5 + 0.5 * sin($t / 29.0 + $seed * 0.9) * cos($t / 11.0 + $seed);   // 0…1, płynnie
        $humidity = (int) round(max(35, min(100, 72 + 18 * $wetness - 10 * cos(2 * M_PI * ($hour - 15) / 24) - 5 + $this->noise($seed + 3, $t, 4))));

        // --- ciśnienie: wolne zmiany, niższe przy „mokrej” pogodzie
        $pressure = (int) round(1015 + 9 * sin($t / 53.0 + $seed) - 8 * ($wetness - 0.5));

        // --- wiatr: płynny, silniej nad morzem / na północy Polski i na Morzu Egejskim
        $coastal = ($station->getCountry() === Country::PL && $lat > 53.8) || $station->getCountry() === Country::GR ? 1.35 : 1.0;
        $wind = max(0.0, (9 + 7 * sin($t / 23.0 + $seed * 1.3) + 6 * $wetness + $this->noise($seed + 7, $t, 2.5)) * $coastal);

        // --- opady: tylko przy dużej „wilgotności” frontu
        $precipitation = 0.0;
        if ($wetness > 0.62) {
            $precipitation = round(($wetness - 0.62) * 9 * (0.6 + 0.4 * abs(sin($t / 5.0 + $seed))), 1);
        }

        // --- stan nieba (reguły jak w życiu)
        $condition = match (true) {
            $precipitation >= 2.5 && $temperature >= 16 => WeatherCondition::STORM,
            $precipitation > 0.1 && $temperature <= 1.0 => WeatherCondition::SNOW,
            $precipitation > 0.1 => WeatherCondition::RAIN,
            $wind >= 40 => WeatherCondition::WIND,
            $humidity >= 96 && $wind < 8 && ($hour < 9 || $hour > 20) => WeatherCondition::FOG,
            $wetness > 0.45 => WeatherCondition::CLOUDS,
            default => WeatherCondition::CLEAR,
        };

        return [
            'temperature' => round($temperature, 1),
            'feelsLike' => round($this->feelsLike($temperature, $wind, $humidity), 1),
            'humidity' => $humidity,
            'pressure' => $pressure,
            'windSpeed' => round($wind, 1),
            'precipitation' => $precipitation,
            'condition' => $condition,
        ];
    }

    /** Temperatura odczuwalna: wychłodzenie wiatrem przy zimnie, „parność” przy upale. */
    private function feelsLike(float $temp, float $windKmh, int $humidity): float
    {
        if ($temp <= 10 && $windKmh > 4.8) {
            $v = $windKmh ** 0.16;

            return 13.12 + 0.6215 * $temp - 11.37 * $v + 0.3965 * $temp * $v;
        }
        if ($temp >= 27) {
            return $temp + 0.06 * max(0, $humidity - 40);
        }

        return $temp;
    }

    /** Deterministyczny „szum” w zakresie ±$amp (te same dane wejściowe → ta sama wartość). */
    private function noise(int $seed, float $t, float $amp): float
    {
        $x = sin($seed * 12.9898 + $t * 78.233) * 43758.5453;

        return ($x - floor($x) - 0.5) * 2 * $amp;
    }

    /** @param array{temperature: float, feelsLike: float, humidity: int, pressure: int, windSpeed: float, precipitation: float, condition: WeatherCondition} $w */
    private function apply(Forecast $f, array $w): void
    {
        $f->setTemperature($w['temperature'])
            ->setFeelsLike($w['feelsLike'])
            ->setHumidity($w['humidity'])
            ->setPressure($w['pressure'])
            ->setWindSpeed($w['windSpeed'])
            ->setPrecipitation($w['precipitation'])
            ->setCondition($w['condition'])
            ->setSource(ForecastSource::GENERATED)
            ->setUpdatedAt(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
    }
}
