<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\City;
use App\Entity\Station;
use App\Entity\WeatherWarning;
use App\Enum\Country;
use App\Repository\CityRepository;
use App\Repository\StationRepository;
use App\Repository\WeatherWarningRepository;
use App\Service\RankingService;
use App\Service\WeatherInterpolator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api', name: 'api_', methods: ['GET'], format: 'json', stateless: true)]
final class ApiController extends AbstractController
{
    #[Route('/cities', name: 'cities')]
    public function cities(CityRepository $cities): JsonResponse
    {
        return $this->json(array_map(self::city(...), $cities->findBy([], ['id' => 'ASC'])));
    }

    #[Route('/cities/{id<\d+>}/forecast', name: 'forecast')]
    public function forecast(int $id, Request $request, CityRepository $cities, WeatherInterpolator $weather): JsonResponse
    {
        $interval = $request->query->all()['interval'] ?? '3h';
        if (!in_array($interval, ['3h', 'daily'], true)) {
            return $this->json(['error' => 'Invalid interval'], 400);
        }
        $city = $cities->find($id);
        if (!$city) {
            return $this->json(['error' => 'City not found'], 404);
        }

        $nearest = $weather->nearestStations($city->getLatitude(), $city->getLongitude());
        $steps = $weather->forecastFor($nearest);
        $timezone = $city->getCountry()->timezone();
        if ($interval === 'daily') {
            $rows = $weather->daily($steps, $timezone);
            foreach ($rows as $i => $row) {
                $rows[$i]['date'] = $row['date']->format('Y-m-d');
            }
        } else {
            $rows = $steps;
            $tz = new \DateTimeZone($timezone);
            foreach ($steps as $i => $step) {
                $rows[$i]['at'] = $step['at']->setTimezone($tz)->format(DATE_ATOM);
            }
        }

        return $this->json(['city' => self::city($city), 'interval' => $interval, 'forecast' => $rows]);
    }

    #[Route('/stations', name: 'stations')]
    public function stations(StationRepository $stations): JsonResponse
    {
        return $this->json(array_map(static fn (Station $s): array => [
            'id' => $s->getId(), 'code' => $s->getCode(), 'name' => $s->getName(),
            'country' => $s->getCountry(), 'region' => $s->getRegion(),
            'lat' => $s->getLatitude(), 'lng' => $s->getLongitude(),
        ], $stations->findAllActive()));
    }

    #[Route('/warnings', name: 'warnings')]
    public function warnings(WeatherWarningRepository $warnings): JsonResponse
    {
        $active = $warnings->createQueryBuilder('w')
            ->where('w.startsAt <= :now AND w.endsAt >= :now')
            ->setParameter('now', new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->orderBy('w.level', 'DESC')
            ->getQuery()->getResult();

        return $this->json(array_map(static fn (WeatherWarning $w): array => [
            'id' => $w->getId(), 'type' => $w->getType(), 'level' => $w->getLevel(),
            'country' => $w->getCountry(), 'region' => $w->getRegion(),
            'startsAt' => $w->getStartsAt()->format(DATE_ATOM), 'endsAt' => $w->getEndsAt()->format(DATE_ATOM),
            'titlePl' => $w->getTitlePl(), 'titleEn' => $w->getTitleEn(),
            'descriptionPl' => $w->getDescriptionPl(), 'descriptionEn' => $w->getDescriptionEn(),
        ], $active));
    }

    #[Route('/ranking', name: 'ranking')]
    public function ranking(Request $request, RankingService $ranking): JsonResponse
    {
        $params = $request->query->all();
        $metric = $params['metric'] ?? 'warm';
        $code = $params['country'] ?? 'PL';
        $country = is_string($code) ? Country::tryFrom($code) : null;
        $day = filter_var($params['day'] ?? 0, FILTER_VALIDATE_INT);
        if (!$country || !in_array($metric, RankingService::METRICS, true) || $day === false || $day < 0 || $day >= RankingService::DAYS) {
            return $this->json(['error' => 'Invalid country, metric or day'], 400);
        }

        $rows = $ranking->top($metric, $country, $day);
        foreach ($rows as $i => $row) {
            $rows[$i]['city'] = self::city($row['city']);
            $rows[$i]['avgWind'] = round($row['avgWind'], 1);
        }

        return $this->json($rows);
    }

    private static function city(City $city): array
    {
        return [
            'id' => $city->getId(), 'namePl' => $city->getNamePl(), 'nameEn' => $city->getNameEn(),
            'country' => $city->getCountry(), 'region' => $city->getRegion(),
            'lat' => $city->getLatitude(), 'lng' => $city->getLongitude(), 'population' => $city->getPopulation(),
        ];
    }
}
