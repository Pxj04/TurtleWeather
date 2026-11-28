<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Forecast;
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
            } catch (\Throwable $e) {
                ++$summary['stationsFailed'];
                $summary['errors'][] = sprintf('%s (%s): %s', $station->getCode(), $station->getName(), $this->redactApiKey($e->getMessage()));
            }
        }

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

        $items = $this->fetchStationForecasts($station);
        $utc = new \DateTimeZone('UTC');
        $now = new \DateTimeImmutable('now', $utc);

        $times = [];
        foreach ($items as $item) {
            if (isset($item['dt']) && is_numeric($item['dt'])) {
                $ts = (int) $item['dt'];
                $times[$ts] = (new \DateTimeImmutable('@'.$ts))->setTimezone($utc);
            }
        }

        if ($times === []) {
            return ['created' => 0, 'updated' => 0, 'skippedLocked' => 0];
        }

        ksort($times);
        $firstTime = reset($times);
        $lastTime = end($times);
        $existing = $this->forecastRepository->findByStationInRangeIndexedByTimestamp($station, $firstTime, $lastTime);

        $created = 0;
        $updated = 0;
        $skippedLocked = 0;

        foreach ($items as $item) {
            if (!isset($item['dt'], $item['main']) || !is_numeric($item['dt']) || !is_array($item['main'])) {
                continue;
            }

            $ts = (int) $item['dt'];
            $forecastAt = $times[$ts];
            $forecast = $existing[$ts] ?? null;

            if ($forecast !== null && $forecast->isLocked()) {
                ++$skippedLocked;
                continue;
            }

            if ($forecast === null) {
                $forecast = new Forecast($station, $forecastAt);
                $this->em->persist($forecast);
                $existing[$ts] = $forecast;
                ++$created;
            } else {
                ++$updated;
            }

            $windMs = (float) ($item['wind']['speed'] ?? 0.0);
            $windKmh = round($windMs * 3.6, 1);

            $rainMm = (float) ($item['rain']['3h'] ?? 0.0);
            $snowMm = (float) ($item['snow']['3h'] ?? 0.0);
            $precipitation = round($rainMm + $snowMm, 2);

            $owmCode = (int) ($item['weather'][0]['id'] ?? 800);

            $forecast
                ->setTemperature(round((float) ($item['main']['temp'] ?? 0.0), 1))
                ->setFeelsLike(round((float) ($item['main']['feels_like'] ?? ($item['main']['temp'] ?? 0.0)), 1))
                ->setHumidity((int) ($item['main']['humidity'] ?? 0))
                ->setPressure((int) ($item['main']['pressure'] ?? 1013))
                ->setWindSpeed($windKmh)
                ->setPrecipitation($precipitation)
                ->setCondition(self::mapCondition($owmCode, $windKmh))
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
            $owmCode >= 200 && $owmCode < 300 => WeatherCondition::STORM,
            $owmCode >= 300 && $owmCode < 600 => WeatherCondition::RAIN,
            $owmCode >= 600 && $owmCode < 700 => WeatherCondition::SNOW,
            $owmCode >= 700 && $owmCode < 800 => WeatherCondition::FOG,
            $windKmh >= self::WINDY_THRESHOLD_KMH => WeatherCondition::WIND,
            $owmCode === 800 => WeatherCondition::CLEAR,
            default => WeatherCondition::CLOUDS,
        };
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
            if ($statusCode !== 200) {
                throw new \RuntimeException(sprintf('OpenWeatherMap zwrócił HTTP %d.', $statusCode));
            }

            /** @var array<string, mixed> $payload */
            $payload = $response->toArray();
        } catch (HttpClientExceptionInterface $e) {
            throw new \RuntimeException('Błąd połączenia z OpenWeatherMap: '.$this->redactApiKey($e->getMessage()), 0, $e);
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
