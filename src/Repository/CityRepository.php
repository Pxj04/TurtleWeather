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
        $normalized = mb_strtolower(trim($query));
        if ($normalized === '') {
            return [];
        }

        $ascii = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $normalized) ?: $normalized;

        return $this->createQueryBuilder('c')
            ->andWhere('c.searchName LIKE :q')
            ->setParameter('q', '%'.$ascii.'%')
            ->orderBy('c.population', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
