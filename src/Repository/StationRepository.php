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
 * @extends ServiceEntityRepository<Station>
 */
class StationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Station::class);
    }

    public const SORTABLE = [
        'code' => 's.code',
        'name' => 's.name',
        'country' => 's.country',
        'region' => 's.region',
        'active' => 's.active',
    ];

    /**
     * Lista stacji w panelu (WF-34, WF-37): szukanie po kodzie, nazwie lub regionie,
     * filtry kraju i aktywności, sortowanie i stronicowanie.
     *
     * @return Page<Station>
     */
    public function findAdminPage(ListQuery $list): Page
    {
        $qb = $this->createQueryBuilder('s');

        if ($list->search !== '') {
            $qb->andWhere('LOWER(s.name) LIKE :q OR LOWER(s.code) LIKE :q OR LOWER(s.region) LIKE :q')
                ->setParameter('q', '%'.addcslashes(mb_strtolower($list->search), '%_\\').'%');
        }
        if (($country = $list->filter('country')) !== null) {
            $qb->andWhere('s.country = :country')->setParameter('country', $country);
        }
        if (($active = $list->filter('active')) !== null) {
            $qb->andWhere('s.active = :active')->setParameter('active', $active === 'yes');
        }

        $qb->orderBy(self::SORTABLE[$list->sort], $list->direction)->addOrderBy('s.code', 'ASC');

        return Page::fromQuery($qb, $list);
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
