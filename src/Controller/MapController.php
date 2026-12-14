<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Forecast;
use App\Entity\WeatherWarning;
use App\Repository\StationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Dane dla mapy pogody (WF-13, WF-14, WF-22). Przeglądarka korzysta tylko z naszych danych (SRS 2.1).
 * To wewnętrzny endpoint strony, nie publiczne API z rozdziału 3.12.
 */
#[Route('/{_locale}/map', requirements: ['_locale' => 'pl|en'])]
final class MapController extends AbstractController
{
    /** 5 dni co 3 h = 40 kroków (+1 na krok bieżący). */
    private const MAX_STEPS = 41;

    #[Route('/data.json', name: 'app_map_data', methods: ['GET'])]
    public function data(Request $request, StationRepository $stationRepository, EntityManagerInterface $em): JsonResponse
    {
        $locale = $request->getLocale();
        $utc = new \DateTimeZone('UTC');
        $now = new \DateTimeImmutable('now', $utc);

        $stations = $stationRepository->findAllActive();

        /** @var list<array{sid: int, forecastAt: \DateTimeImmutable, temperature: float, feelsLike: float, humidity: int, pressure: int, windSpeed: float, precipitation: float, condition: \App\Enum\WeatherCondition, source: \App\Enum\ForecastSource}> $rows */
        $rows = $em->createQueryBuilder()
            ->select('IDENTITY(f.station) AS sid', 'f.forecastAt', 'f.temperature', 'f.feelsLike', 'f.humidity', 'f.pressure', 'f.windSpeed', 'f.precipitation', 'f.condition', 'f.source')
            ->from(Forecast::class, 'f')
            ->join('f.station', 's')
            ->andWhere('s.active = true')
            ->andWhere('f.forecastAt >= :from')
            ->setParameter('from', $now->modify('-3 hours'))
            ->orderBy('f.forecastAt', 'ASC')
            ->getQuery()
            ->getArrayResult();

        // Oś czasu: wspólne kroki dla wszystkich stacji.
        $timestamps = [];
        foreach ($rows as $row) {
            $timestamps[$row['forecastAt']->getTimestamp()] = true;
        }
        $timestamps = array_keys($timestamps);
        sort($timestamps);

        // Pierwszy krok to ten, który obejmuje "teraz".
        $nowTs = $now->getTimestamp();
        while (count($timestamps) > 1 && $timestamps[1] <= $nowTs) {
            array_shift($timestamps);
        }
        $timestamps = array_slice($timestamps, 0, self::MAX_STEPS);
        $stepIndex = array_flip($timestamps);

        // Wartości: values[stationId][krok] = [temp, odczuwalna, wiatr km/h, opad mm, stan nieba, źródło, wilgotność, ciśnienie]
        $values = [];
        foreach ($rows as $row) {
            $i = $stepIndex[$row['forecastAt']->getTimestamp()] ?? null;
            if ($i === null) {
                continue;
            }
            $values[$row['sid']][$i] = [
                round($row['temperature'], 1),
                round($row['feelsLike'], 1),
                round($row['windSpeed'], 1),
                round($row['precipitation'], 1),
                $row['condition'] instanceof \BackedEnum ? $row['condition']->value : (string) $row['condition'],
                $row['source'] instanceof \BackedEnum ? $row['source']->value : (string) $row['source'],
                $row['humidity'],
                $row['pressure'],
            ];
        }

        $stationsOut = [];
        foreach ($stations as $station) {
            $series = array_fill(0, count($timestamps), null);
            foreach ($values[$station->getId()] ?? [] as $i => $v) {
                $series[$i] = $v;
            }
            $stationsOut[] = [
                'code' => $station->getCode(),
                'name' => $station->getName(),
                'country' => $station->getCountry()->value,
                'region' => $station->getRegion(),
                'lat' => $station->getLatitude(),
                'lng' => $station->getLongitude(),
                'v' => $series,
            ];
        }

        /** @var list<WeatherWarning> $warnings */
        $warnings = $em->createQueryBuilder()
            ->select('w')
            ->from(WeatherWarning::class, 'w')
            ->andWhere('w.endsAt >= :now')
            ->setParameter('now', $now)
            ->orderBy('w.level', 'DESC')
            ->addOrderBy('w.startsAt', 'ASC')
            ->getQuery()
            ->getResult();

        $warningsOut = array_map(static fn (WeatherWarning $w): array => [
            'country' => $w->getCountry()->value,
            'region' => $w->getRegion(),
            'type' => $w->getType(),
            'level' => $w->getLevel(),
            'title' => $w->getTitle($locale),
            'description' => $w->getDescription($locale),
            'startsAt' => $w->getStartsAt()->getTimestamp(),
            'endsAt' => $w->getEndsAt()->getTimestamp(),
        ], $warnings);

        $payload = [
            'steps' => $timestamps,
            'stations' => $stationsOut,
            'warnings' => $warningsOut,
        ];

        // Bez max-age: zmiany z panelu (ostrzeżenia, stacje, prognozy) muszą być widoczne od razu.
        // ETag sprawia, że gdy nic się nie zmieniło, przeglądarka dostaje tylko krótkie 304.
        $response = new JsonResponse();
        $response->setEtag(md5(serialize($payload)));
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-cache');
        if ($response->isNotModified($request)) {
            return $response;
        }

        return $response->setData(['generatedAt' => $now->getTimestamp()] + $payload);
    }
}
