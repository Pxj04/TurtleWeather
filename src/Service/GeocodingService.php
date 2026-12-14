<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\Country;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Wyszukiwanie współrzędnych miejscowości w OpenWeatherMap Geocoding API (WF-33).
 * Używane tylko w panelu przy dodawaniu/edycji miejscowości.
 */
final class GeocodingService
{
    private const API_URL = 'https://api.openweathermap.org/geo/1.0/direct';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        #[Autowire('%env(OWM_API_KEY)%')]
        private readonly string $apiKey,
    ) {
    }

    public function isAvailable(): bool
    {
        return trim($this->apiKey) !== '';
    }

    /**
     * @return list<array{name: string, region: string, lat: float, lng: float}>
     *
     * @throws \RuntimeException gdy API nie odpowiada
     */
    public function search(string $name, Country $country, string $locale): array
    {
        if (!$this->isAvailable() || trim($name) === '') {
            return [];
        }

        try {
            $rows = $this->httpClient->request('GET', self::API_URL, [
                'query' => ['q' => trim($name).','.$country->value, 'limit' => 5, 'appid' => trim($this->apiKey)],
                'timeout' => 10,
            ])->toArray();
        } catch (HttpClientExceptionInterface) {
            throw new \RuntimeException('OpenWeatherMap Geocoding API nie odpowiada.');
        }

        $results = [];
        foreach ($rows as $row) {
            if (!\is_array($row) || !isset($row['lat'], $row['lon'])) {
                continue;
            }
            $results[] = [
                'name' => (string) ($row['local_names'][$locale] ?? $row['name'] ?? ''),
                'region' => (string) ($row['state'] ?? ''),
                'lat' => round((float) $row['lat'], 5),
                'lng' => round((float) $row['lon'], 5),
            ];
        }

        return $results;
    }
}
