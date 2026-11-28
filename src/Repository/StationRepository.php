<?php

declare(strict_types=1);

namespace App\Repository;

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
}
