<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Forecast;
use App\Entity\ImportRun;
use App\Entity\Station;
use App\Enum\ForecastSource;
use App\Enum\WeatherCondition;
use App\Repository\ForecastRepository;
use App\Repository\StationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class OpenWeatherImportService
{
    private const API_URL = 'https://api.openweathermap.org/data/2.5/forecast';
    private const WINDY_THRESHOLD_KMH = 40.0;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly StationRepository $stationRepository,
        private readonly ForecastRepository $forecastRepository,
        private readonly HttpClientInterface $httpClient,
        #[Autowire('%env(OWM_API_KEY)%')]
        private readonly string $apiKey,
    ) {
    }

    public function hasApiKey(): bool
    {
        return trim($this->apiKey) !== '';
    }

    /**
     * @param list<Station>|null $stations Null oznacza wszystkie aktywne stacje.
     *
     * @return array{stationsOk: int, stationsFailed: int, created: int, updated: int, skippedLocked: int, errors: list<string>}
     */
    public function importAll(?array $stations = null): array
    {
        if (!$this->hasApiKey()) {
            throw new \RuntimeException('Brak klucza OWM_API_KEY. Ustaw go w pliku .env.local.');
        }

        $startedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $stations ??= $this->stationRepository->findAllActive();

        $summary = [
            'stationsOk' => 0,
            'stationsFailed' => 0,
            'created' => 0,
            'updated' => 0,
            'skippedLocked' => 0,
            'errors' => [],
        ];

        foreach ($stations as $station) {
            try {
                $stats = $this->importStation($station);
                ++$summary['stationsOk'];
                $summary['created'] += $stats['created'];
                $summary['updated'] += $stats['updated'];
                $summary['skippedLocked'] += $stats['skippedLocked'];
            } catch (\RuntimeException $e) {
                ++$summary['stationsFailed'];
                $summary['errors'][] = sprintf('%s (%s): %s', $station->getCode(), $station->getName(), $this->redactApiKey($e->getMessage()));

                // Błąd autoryzacji (401) lub limitu zapytań (429) dotyczy całego konta – przerywamy od razu.
                if (\in_array($e->getCode(), [401, 429], true)) {
                    break;
                }
            } catch (\Throwable $e) {
                ++$summary['stationsFailed'];
                $summary['errors'][] = sprintf('%s (%s): błąd zapisu do bazy: %s', $station->getCode(), $station->getName(), $e->getMessage());
                break;
            }
        }

        $this->em->persist(new ImportRun(
            $startedAt,
            $summary['stationsOk'],
            $summary['stationsFailed'],
            $summary['created'] + $summary['updated'] + $summary['skippedLocked'],
        ));
        $this->em->flush();

        return $summary;
    }

    /**
     * @return array{created: int, updated: int, skippedLocked: int}
     */
    public function importStation(Station $station): array
    {
        if (!$this->hasApiKey()) {
            throw new \RuntimeException('Brak klucza OWM_API_KEY. Ustaw go w pliku .env.local.');
        }

        $rows = $this->parseItems($this->fetchStationForecasts($station));
        if ($rows === []) {
            throw new \RuntimeException('OpenWeatherMap nie zwrócił żadnych poprawnych prognoz.');
        }

        $times = array_column($rows, 'forecastAt');
        $firstTime = $times[0];
        $lastTime = $times[\count($times) - 1];
        $existing = $this->forecastRepository->findByStationInRangeIndexedByTimestamp($station, $firstTime, $lastTime);
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        $created = 0;
        $updated = 0;
        $skippedLocked = 0;

        foreach ($rows as $ts => $row) {
            $forecast = $existing[$ts] ?? null;

            // Prognozy zablokowane przez administratora (isLocked = true) nigdy nie są nadpisywane (WF-42).
            if ($forecast !== null && $forecast->isLocked()) {
                ++$skippedLocked;
                continue;
            }

            if ($forecast === null) {
                $forecast = new Forecast($station, $row['forecastAt']);
                $this->em->persist($forecast);
                ++$created;
            } else {
                ++$updated;
            }

            $forecast
                ->setTemperature($row['temperature'])
                ->setFeelsLike($row['feelsLike'])
                ->setHumidity($row['humidity'])
                ->setPressure($row['pressure'])
                ->setWindSpeed($row['windSpeed'])
                ->setPrecipitation($row['precipitation'])
                ->setCondition($row['condition'])
                ->setSource(ForecastSource::API)
                ->setUpdatedAt($now);
        }

        $this->em->flush();

        return [
            'created' => $created,
            'updated' => $updated,
            'skippedLocked' => $skippedLocked,
        ];
    }

    public static function mapCondition(int $owmCode, float $windKmh): WeatherCondition
    {
        return match (true) {
            $owmCode === 781, $owmCode >= 200 && $owmCode < 300 => WeatherCondition::STORM,
            $owmCode >= 300 && $owmCode < 600 => WeatherCondition::RAIN,
            $owmCode >= 600 && $owmCode < 700 => WeatherCondition::SNOW,
            $owmCode === 771 => WeatherCondition::WIND,
            $owmCode >= 700 && $owmCode < 800 => WeatherCondition::FOG,
            $windKmh >= self::WINDY_THRESHOLD_KMH => WeatherCondition::WIND,
            $owmCode === 800 => WeatherCondition::CLEAR,
            default => WeatherCondition::CLOUDS,
        };
    }

    /**
     * Waliduje i deduplikuje wpisy z OWM po znaczniku czasu UTC przed zmianą jakichkolwiek encji.
     *
     * @param list<array<string, mixed>> $items
     *
     * @return array<int, array{forecastAt: \DateTimeImmutable, temperature: float, feelsLike: float, humidity: int, pressure: int, windSpeed: float, precipitation: float, condition: WeatherCondition}>
     */
    private function parseItems(array $items): array
    {
        $utc = new \DateTimeZone('UTC');
        $parsed = [];

        foreach ($items as $item) {
            if (
                !isset($item['dt'], $item['main'])
                || !is_numeric($item['dt'])
                || !is_array($item['main'])
                || !isset($item['main']['temp'], $item['main']['humidity'], $item['main']['pressure'])
                || !is_numeric($item['main']['temp'])
                || !is_numeric($item['main']['humidity'])
                || !is_numeric($item['main']['pressure'])
            ) {
                continue;
            }

            $ts = (int) $item['dt'];
            $windMs = isset($item['wind']['speed']) && is_numeric($item['wind']['speed']) ? (float) $item['wind']['speed'] : 0.0;
            $windKmh = round($windMs * 3.6, 1);

            $rainMm = isset($item['rain']['3h']) && is_numeric($item['rain']['3h']) ? (float) $item['rain']['3h'] : 0.0;
            $snowMm = isset($item['snow']['3h']) && is_numeric($item['snow']['3h']) ? (float) $item['snow']['3h'] : 0.0;
            $owmCode = isset($item['weather'][0]['id']) && is_numeric($item['weather'][0]['id']) ? (int) $item['weather'][0]['id'] : 800;

            $temp = (float) $item['main']['temp'];
            $feelsLike = isset($item['main']['feels_like']) && is_numeric($item['main']['feels_like']) ? (float) $item['main']['feels_like'] : $temp;

            $parsed[$ts] = [
                'forecastAt' => (new \DateTimeImmutable('@'.$ts))->setTimezone($utc),
                'temperature' => round($temp, 1),
                'feelsLike' => round($feelsLike, 1),
                'humidity' => (int) round((float) $item['main']['humidity']),
                'pressure' => (int) round((float) $item['main']['pressure']),
                'windSpeed' => $windKmh,
                'precipitation' => round($rainMm + $snowMm, 2),
                'condition' => self::mapCondition($owmCode, $windKmh),
            ];
        }

        ksort($parsed);

        return $parsed;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchStationForecasts(Station $station): array
    {
        try {
            $response = $this->httpClient->request('GET', self::API_URL, [
                'query' => [
                    'lat' => $station->getLatitude(),
                    'lon' => $station->getLongitude(),
                    'appid' => trim($this->apiKey),
                    'units' => 'metric',
                ],
                'timeout' => 15,
            ]);

            $statusCode = $response->getStatusCode();
            if ($statusCode === 401) {
                throw new \RuntimeException('OpenWeatherMap HTTP 401 (nieprawidłowy lub jeszcze nieaktywny klucz API – nowy klucz aktywuje się do ~2h).', 401);
            }
            if ($statusCode === 429) {
                $retryAfter = $response->getHeaders(false)['retry-after'][0] ?? null;
                $suffix = $retryAfter !== null ? sprintf(' (Retry-After: %ss)', $retryAfter) : '';
                throw new \RuntimeException('OpenWeatherMap HTTP 429 – przekroczony limit zapytań'.$suffix.'.', 429);
            }
            if ($statusCode !== 200) {
                throw new \RuntimeException(sprintf('OpenWeatherMap zwrócił HTTP %d.', $statusCode));
            }

            /** @var array<string, mixed> $payload */
            $payload = $response->toArray();
        } catch (HttpClientExceptionInterface $e) {
            throw new \RuntimeException('Błąd połączenia z OpenWeatherMap: '.$this->redactApiKey($e->getMessage()));
        }

        if (!isset($payload['list']) || !is_array($payload['list'])) {
            throw new \RuntimeException('Nieprawidłowa odpowiedź OpenWeatherMap (brak pola "list").');
        }

        return array_values(array_filter($payload['list'], 'is_array'));
    }

    private function redactApiKey(string $message): string
    {
        return (string) preg_replace('/appid=[^&\s"\']+/', 'appid=***', $message);
    }
}
