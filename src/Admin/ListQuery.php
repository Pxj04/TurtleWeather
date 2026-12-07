<?php

declare(strict_types=1);

namespace App\Admin;

use Symfony\Component\HttpFoundation\Request;

/**
 * Parametry list w panelu administratora (WF-37): wyszukiwanie, sortowanie, strona.
 * Kolumny sortowania są z białej listy, więc nic z adresu nie trafia wprost do zapytania SQL.
 * Wspólne dla wszystkich list panelu (użytkownicy, później prognozy, stacje…).
 */
final class ListQuery
{
    public const PER_PAGE = 20;

    private function __construct(
        public readonly string $search,
        public readonly string $sort,
        public readonly string $direction,
        public readonly int $page,
        /** @var array<string, string> dodatkowe filtry (np. rola, status) */
        public readonly array $filters,
    ) {
    }

    /**
     * @param list<string>                $sortable    dozwolone kolumny sortowania (pierwsza = domyślna)
     * @param array<string, list<string>|string> $filterOptions nazwa filtra => dozwolone wartości
     *                                                          albo wyrażenie regularne (np. data RRRR-MM-DD)
     */
    public static function fromRequest(Request $request, array $sortable, string $defaultDirection = 'asc', array $filterOptions = []): self
    {
        $query = $request->query;

        $sort = (string) $query->get('sort', $sortable[0]);
        if (!\in_array($sort, $sortable, true)) {
            $sort = $sortable[0];
        }

        $direction = strtolower((string) $query->get('dir', $defaultDirection));
        if (!\in_array($direction, ['asc', 'desc'], true)) {
            $direction = $defaultDirection;
        }

        $filters = [];
        foreach ($filterOptions as $name => $allowed) {
            $value = (string) $query->get($name, '');
            $ok = \is_string($allowed) ? $value !== '' && preg_match($allowed, $value) === 1 : \in_array($value, $allowed, true);
            if ($ok) {
                $filters[$name] = $value;
            }
        }

        return new self(
            search: mb_substr(trim((string) $query->get('q', '')), 0, 100),
            sort: $sort,
            direction: $direction,
            page: max(1, $query->getInt('page', 1)),
            filters: $filters,
        );
    }

    public function filter(string $name): ?string
    {
        return $this->filters[$name] ?? null;
    }

    public function offset(): int
    {
        return ($this->page - 1) * self::PER_PAGE;
    }

    /** Parametry do budowania linków (sortowanie, stronicowanie) z zachowaniem pozostałych. */
    public function params(): array
    {
        return array_filter([
            'q' => $this->search,
            'sort' => $this->sort,
            'dir' => $this->direction,
            ...$this->filters,
        ], static fn ($v) => $v !== '' && $v !== null);
    }
}
