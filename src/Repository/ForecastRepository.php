<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Forecast;
use App\Entity\Station;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Forecast>
 */
class ForecastRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Forecast::class);
    }

    /**
     * @param list<Station> $stations
     *
     * @return list<Forecast>
     */
    public function findUpcomingForStations(array $stations, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        if ($stations === []) {
            return [];
        }

        $utc = new \DateTimeZone('UTC');

        return $this->createQueryBuilder('f')
            ->andWhere('f.station IN (:stations)')
            ->andWhere('f.forecastAt >= :from')
            ->andWhere('f.forecastAt <= :to')
            ->setParameter('stations', $stations)
            ->setParameter('from', $from->setTimezone($utc))
            ->setParameter('to', $to->setTimezone($utc))
            ->orderBy('f.forecastAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findOneByStationAndTime(Station $station, \DateTimeImmutable $forecastAt): ?Forecast
    {
        return $this->findOneBy([
            'station' => $station,
            'forecastAt' => $forecastAt->setTimezone(new \DateTimeZone('UTC')),
        ]);
    }

    /**
     * @return array<int, Forecast>
     */
    public function findByStationInRangeIndexedByTimestamp(
        Station $station,
        \DateTimeImmutable $from,
        \DateTimeImmutable $to,
    ): array {
        $utc = new \DateTimeZone('UTC');

        /** @var list<Forecast> $rows */
        $rows = $this->createQueryBuilder('f')
            ->andWhere('f.station = :station')
            ->andWhere('f.forecastAt >= :from')
            ->andWhere('f.forecastAt <= :to')
            ->setParameter('station', $station)
            ->setParameter('from', $from->setTimezone($utc))
            ->setParameter('to', $to->setTimezone($utc))
            ->getQuery()
            ->getResult();

        $indexed = [];
        foreach ($rows as $forecast) {
            $indexed[$forecast->getForecastAt()->getTimestamp()] = $forecast;
        }

        return $indexed;
    }
}
