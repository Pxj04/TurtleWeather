<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\WeatherWarning;
use App\Enum\Country;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<WeatherWarning>
 */
class WeatherWarningRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WeatherWarning::class);
    }

    /** @return list<WeatherWarning> */
    public function findActiveForCity(Country $country, string $region, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        return $this->createQueryBuilder('w')
            ->andWhere('w.country = :country')
            ->andWhere('w.region IS NULL OR w.region = :region')
            ->andWhere('w.startsAt <= :now')
            ->andWhere('w.endsAt >= :now')
            ->setParameter('country', $country)
            ->setParameter('region', $region)
            ->setParameter('now', $now)
            ->orderBy('w.level', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
