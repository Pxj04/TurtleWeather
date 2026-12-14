<?php

declare(strict_types=1);

namespace App\Repository;

use App\Admin\ListQuery;
use App\Admin\Page;
use App\Entity\City;
use App\Enum\Country;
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

    public const SORTABLE = [
        'name' => 'c.namePl',
        'country' => 'c.country',
        'region' => 'c.region',
        'population' => 'c.population',
    ];

    /**
     * Lista miejscowości w panelu (WF-33, WF-37): szukanie po nazwie lub regionie, filtr kraju,
     * sortowanie i stronicowanie.
     *
     * @return Page<City>
     */
    public function findAdminPage(ListQuery $list): Page
    {
        $qb = $this->createQueryBuilder('c');

        $q = City::normalizeSearchText($list->search);
        if ($q !== '') {
            $qb->andWhere('c.searchName LIKE :q OR LOWER(c.region) LIKE :r')
                ->setParameter('q', '%'.addcslashes($q, '%_\\').'%')
                ->setParameter('r', '%'.addcslashes(mb_strtolower($list->search), '%_\\').'%');
        }
        if (($country = $list->filter('country')) !== null) {
            $qb->andWhere('c.country = :country')->setParameter('country', $country);
        }

        $qb->orderBy(self::SORTABLE[$list->sort], $list->direction)->addOrderBy('c.id', 'ASC');

        return Page::fromQuery($qb, $list);
    }

    /** Regiony już użyte w bazie — podpowiedzi w formularzach miejscowości i stacji. @return list<string> */
    public function regions(): array
    {
        return array_column($this->createQueryBuilder('c')
            ->select('DISTINCT c.region')
            ->where("c.region <> ''")
            ->orderBy('c.region')
            ->getQuery()->getScalarResult(), 'region');
    }

    /** Regiony pogrupowane po kraju, np. ['PL' => ['Mazovia', …], …] — do wyboru regionu ostrzeżenia. @return array<string, list<string>> */
    public function regionsByCountry(): array
    {
        $rows = $this->createQueryBuilder('c')
            ->select('DISTINCT c.country, c.region')
            ->where("c.region <> ''")
            ->orderBy('c.country')->addOrderBy('c.region')
            ->getQuery()->getArrayResult();

        $out = [];
        foreach ($rows as $r) {
            $out[$r['country'] instanceof Country ? $r['country']->value : (string) $r['country']][] = $r['region'];
        }

        return $out;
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
