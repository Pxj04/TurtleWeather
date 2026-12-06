<?php

declare(strict_types=1);

namespace App\Repository;

use App\Admin\ListQuery;
use App\Admin\Page;
use App\Entity\AuditLog;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AuditLog>
 */
class AuditLogRepository extends ServiceEntityRepository
{
    public const SORTABLE = ['createdAt', 'actorLabel', 'action'];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AuditLog::class);
    }

    /** @return Page<AuditLog> */
    public function findPage(ListQuery $list): Page
    {
        $qb = $this->createQueryBuilder('l');

        if ($list->search !== '') {
            $qb->andWhere('LOWER(l.actorLabel) LIKE :q OR LOWER(l.subjectLabel) LIKE :q')
                ->setParameter('q', '%'.mb_strtolower($list->search).'%');
        }
        if (($type = $list->filter('type')) !== null) {
            $qb->andWhere('l.subjectType = :type')->setParameter('type', $type);
        }

        $qb->orderBy('l.'.$list->sort, $list->direction)->addOrderBy('l.id', 'DESC');

        return Page::fromQuery($qb, $list);
    }
}
