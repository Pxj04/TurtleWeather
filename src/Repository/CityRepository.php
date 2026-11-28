<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\City;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<City>
 */
class CityRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, City::class);
    }

    /** @return list<City> */
    public function search(string $query, int $limit = 10): array
    {
        $normalized = City::normalizeSearchText($query);
        if ($normalized === '') {
            return [];
        }

        $escaped = addcslashes($normalized, '%_\\');

        return $this->createQueryBuilder('c')
            ->andWhere('c.searchName LIKE :q')
            ->setParameter('q', '%'.$escaped.'%')
            ->orderBy('c.population', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
