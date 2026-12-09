<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AlertRule;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AlertRule>
 */
class AlertRuleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AlertRule::class);
    }

    /** @return list<AlertRule> */
    public function findForUser(User $user): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('c')
            ->innerJoin('r.city', 'c')
            ->andWhere('r.user = :user')
            ->setParameter('user', $user)
            ->orderBy('r.createdAt', 'DESC')
            ->addOrderBy('r.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /** @return list<AlertRule> */
    public function findAllActive(): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('u', 'c')
            ->innerJoin('r.user', 'u')
            ->innerJoin('r.city', 'c')
            ->andWhere('r.isActive = true')
            ->andWhere('u.isBlocked = false')
            ->getQuery()
            ->getResult();
    }
}
