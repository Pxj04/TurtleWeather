<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Forecast;
use App\Entity\Station;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Station>
 */
class StationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Station::class);
    }

    /** @return list<Station> */
    public function findAllActive(): array
    {
        return $this->findBy(['active' => true], ['country' => 'ASC', 'name' => 'ASC']);
    }

    /** @return list<Station> */
    public function withoutCurrentForecast(): array
    {
        // Po imporcie z OWM pierwsza prognoza może dotyczyć dopiero następnego kroku.
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        return $this->createQueryBuilder('s')
            ->leftJoin(Forecast::class, 'f', 'WITH', 'f.station = s AND f.forecastAt > :start AND f.forecastAt <= :end')
            ->where('s.active = true AND f.id IS NULL')
            ->setParameter('start', $now->modify('-3 hours'))
            ->setParameter('end', $now->modify('+3 hours'))
            ->orderBy('s.code')
            ->getQuery()->getResult();
    }
}
