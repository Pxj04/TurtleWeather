<?php

declare(strict_types=1);

namespace App\Repository;

use App\Admin\ListQuery;
use App\Admin\Page;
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

    /** Kolumny sortowania listy w panelu (pierwsza = domyślna) → pole w zapytaniu. */
    public const SORTABLE = [
        'forecastAt' => 'f.forecastAt',
        'station' => 's.name',
        'temperature' => 'f.temperature',
        'source' => 'f.source',
        'updatedAt' => 'f.updatedAt',
    ];

    /**
     * Lista prognoz w panelu (WF-35, WF-37): szukanie po stacji, filtry kraju / stacji / źródła /
     * blokady / dnia, sortowanie i stronicowanie.
     *
     * @return Page<Forecast>
     */
    public function findAdminPage(ListQuery $list): Page
    {
        $qb = $this->createQueryBuilder('f')
            ->addSelect('s')
            ->innerJoin('f.station', 's');

        if ($list->search !== '') {
            $qb->andWhere('LOWER(s.name) LIKE :q OR LOWER(s.code) LIKE :q')
                ->setParameter('q', '%'.mb_strtolower($list->search).'%');
        }
        if (($country = $list->filter('country')) !== null) {
            $qb->andWhere('s.country = :country')->setParameter('country', $country);
        }
        if (($station = $list->filter('station')) !== null) {
            $qb->andWhere('s.id = :station')->setParameter('station', (int) $station);
        }
        if (($source = $list->filter('source')) !== null) {
            $qb->andWhere('f.source = :source')->setParameter('source', $source);
        }
        if (($locked = $list->filter('locked')) !== null) {
            $qb->andWhere('f.isLocked = :locked')->setParameter('locked', $locked === 'yes');
        }
        if (($day = $list->filter('day')) !== null) {
            $from = new \DateTimeImmutable($day.' 00:00:00', new \DateTimeZone('UTC'));
            $qb->andWhere('f.forecastAt >= :from AND f.forecastAt < :to')
                ->setParameter('from', $from)
                ->setParameter('to', $from->modify('+1 day'));
        }

        $qb->orderBy(self::SORTABLE[$list->sort], $list->direction)
            ->addOrderBy('s.name', 'ASC')
            ->addOrderBy('f.id', 'ASC');

        return Page::fromQuery($qb, $list);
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
