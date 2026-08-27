<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Server side pagination result. Lists never load unbounded rows.
 */
final class Paginator
{
    public const DEFAULT_PER_PAGE = 20;
    public const MAX_PER_PAGE     = 100;

    /** @param list<array<string,mixed>> $items */
    public function __construct(
        public readonly array $items,
        public readonly int $total,
        public readonly int $page,
        public readonly int $perPage,
        public readonly string $baseUrl = '',
        /** @var array<string,mixed> */
        public readonly array $queryParams = []
    ) {
    }

    public static function normalisePage(mixed $page): int
    {
        $page = (int) $page;

        return $page < 1 ? 1 : min($page, 100000);
    }

    public static function normalisePerPage(mixed $perPage, int $default = self::DEFAULT_PER_PAGE): int
    {
        $perPage = (int) $perPage;
        if ($perPage < 1) {
            return $default;
        }

        return min($perPage, self::MAX_PER_PAGE);
    }

    public function lastPage(): int
    {
        return max(1, (int) ceil($this->total / max(1, $this->perPage)));
    }

    public function from(): int
    {
        return $this->total === 0 ? 0 : (($this->page - 1) * $this->perPage) + 1;
    }

    public function to(): int
    {
        return min($this->total, $this->page * $this->perPage);
    }

    public function hasPages(): bool
    {
        return $this->lastPage() > 1;
    }

    public function urlFor(int $page): string
    {
        $params         = $this->queryParams;
        $params['page'] = $page;

        return $this->baseUrl . '?' . http_build_query($params);
    }

    /** @return list<int> */
    public function window(int $each = 2): array
    {
        $last  = $this->lastPage();
        $start = max(1, $this->page - $each);
        $end   = min($last, $this->page + $each);

        return range($start, $end);
    }

    public function isEmpty(): bool
    {
        return $this->items === [];
    }
}
