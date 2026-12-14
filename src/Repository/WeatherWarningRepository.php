<?php

declare(strict_types=1);

namespace App\Repository;

use App\Admin\ListQuery;
use App\Admin\Page;
use App\Entity\WeatherWarning;
use App\Enum\Country;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<WeatherWarning>
 */
class WeatherWarningRepository extends ServiceEntityRepository
{
    public const SORTABLE = [
        'startsAt' => 'w.startsAt',
        'endsAt' => 'w.endsAt',
        'level' => 'w.level',
        'country' => 'w.country',
        'type' => 'w.type',
    ];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WeatherWarning::class);
    }

    /**
     * Lista ostrzeżeń w panelu (WF-21, WF-37): szukanie po tytule lub regionie, filtry kraju,
     * stopnia i stanu (trwa / zaplanowane / zakończone), sortowanie i stronicowanie.
     *
     * @return Page<WeatherWarning>
     */
    public function findAdminPage(ListQuery $list): Page
    {
        $qb = $this->createQueryBuilder('w');

        if ($list->search !== '') {
            $qb->andWhere('LOWER(w.titlePl) LIKE :q OR LOWER(w.titleEn) LIKE :q OR LOWER(w.region) LIKE :q')
                ->setParameter('q', '%'.addcslashes(mb_strtolower($list->search), '%_\\').'%');
        }
        if (($country = $list->filter('country')) !== null) {
            $qb->andWhere('w.country = :country')->setParameter('country', $country);
        }
        if (($level = $list->filter('level')) !== null) {
            $qb->andWhere('w.level = :level')->setParameter('level', (int) $level);
        }
        if (($state = $list->filter('state')) !== null) {
            $qb->setParameter('now', new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
            match ($state) {
                'active' => $qb->andWhere('w.startsAt <= :now AND w.endsAt >= :now'),
                'upcoming' => $qb->andWhere('w.startsAt > :now'),
                'expired' => $qb->andWhere('w.endsAt < :now'),
            };
        }

        $qb->orderBy(self::SORTABLE[$list->sort], $list->direction)->addOrderBy('w.id', 'DESC');

        return Page::fromQuery($qb, $list);
    }

    /** @return list<WeatherWarning> */
    public function findActiveForCity(Country $country, string $region, ?\DateTimeImmutable $now = null): array
    {
        $utc = new \DateTimeZone('UTC');
        $now = ($now ?? new \DateTimeImmutable('now', $utc))->setTimezone($utc);

        $qb = $this->createQueryBuilder('w');

        return $qb
            ->andWhere('w.country = :country')
            ->andWhere($qb->expr()->orX('w.region IS NULL', 'w.region = :region'))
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
