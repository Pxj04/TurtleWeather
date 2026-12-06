<?php

declare(strict_types=1);

namespace App\Admin;

use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;

/**
 * Jedna strona wyników listy w panelu (WF-37) — elementy + liczba wszystkich wyników.
 *
 * @template T
 */
final class Page
{
    /**
     * @param list<T> $items
     */
    private function __construct(
        public readonly array $items,
        public readonly int $total,
        public readonly int $page,
        public readonly int $perPage,
    ) {
    }

    /** @return self<mixed> */
    public static function fromQuery(QueryBuilder $qb, ListQuery $list): self
    {
        $qb->setFirstResult($list->offset())->setMaxResults(ListQuery::PER_PAGE);
        $paginator = new Paginator($qb, fetchJoinCollection: false);

        return new self(iterator_to_array($paginator, false), \count($paginator), $list->page, ListQuery::PER_PAGE);
    }

    public function pages(): int
    {
        return max(1, (int) ceil($this->total / $this->perPage));
    }

    public function hasPrevious(): bool
    {
        return $this->page > 1;
    }

    public function hasNext(): bool
    {
        return $this->page < $this->pages();
    }

    public function firstIndex(): int
    {
        return $this->total === 0 ? 0 : ($this->page - 1) * $this->perPage + 1;
    }

    public function lastIndex(): int
    {
        return min($this->total, $this->page * $this->perPage);
    }
}
