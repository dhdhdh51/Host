<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Core\Paginator;

/**
 * Shared data access helpers.
 *
 * Repositories own SQL; services own business rules; controllers own HTTP.
 * Nothing outside a repository writes raw SQL against these tables.
 */
abstract class BaseRepository
{
    protected Database $db;

    /** Table this repository owns. */
    protected string $table = '';

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::instance();
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        return $this->db->selectOne(sprintf('SELECT * FROM `%s` WHERE id = ? LIMIT 1', $this->table), [$id]);
    }

    /** @return array<string,mixed>|null */
    public function findBy(string $column, mixed $value): ?array
    {
        if (!preg_match('/^[a-z_]+$/', $column)) {
            return null;
        }

        return $this->db->selectOne(
            sprintf('SELECT * FROM `%s` WHERE `%s` = ? LIMIT 1', $this->table, $column),
            [$value]
        );
    }

    /** @param array<string,mixed> $data */
    public function create(array $data): int
    {
        return $this->db->insert($this->table, $data);
    }

    /** @param array<string,mixed> $data */
    public function update(int $id, array $data): int
    {
        if ($data === []) {
            return 0;
        }

        return $this->db->update($this->table, $data, 'id = :wid', ['wid' => $id]);
    }

    public function delete(int $id): int
    {
        return $this->db->delete($this->table, 'id = ?', [$id]);
    }

    public function count(string $where = '1', array $params = []): int
    {
        return (int) $this->db->scalar(sprintf('SELECT COUNT(*) FROM `%s` WHERE %s', $this->table, $where), $params);
    }

    /**
     * Runs a paginated query.
     *
     * $selectSql must contain the full statement up to (but excluding) LIMIT,
     * and $countSql must return a single scalar. Both receive the same params.
     *
     * @param array<string|int,mixed> $params
     * @param array<string,mixed>     $queryParams for building page links
     */
    protected function paginateQuery(
        string $selectSql,
        string $countSql,
        array $params,
        int $page,
        int $perPage,
        string $baseUrl = '',
        array $queryParams = []
    ): Paginator {
        $total = (int) $this->db->scalar($countSql, $params);
        $page  = max(1, $page);
        $last  = max(1, (int) ceil($total / max(1, $perPage)));
        if ($page > $last) {
            $page = $last;
        }
        $offset = ($page - 1) * $perPage;

        $rows = $this->db->select($selectSql . sprintf(' LIMIT %d OFFSET %d', $perPage, $offset), $params);

        return new Paginator($rows, $total, $page, $perPage, $baseUrl, $queryParams);
    }

    /**
     * Builds a `column IN (?, ?, ...)` fragment with matching placeholders.
     *
     * @param  list<mixed> $values
     * @return array{0:string,1:list<mixed>}
     */
    protected function inClause(string $column, array $values): array
    {
        if ($values === []) {
            return ['1 = 0', []];
        }
        $placeholders = implode(', ', array_fill(0, count($values), '?'));

        return [sprintf('`%s` IN (%s)', $column, $placeholders), array_values($values)];
    }

    /**
     * Escapes a LIKE search term so % and _ typed by a user are literal.
     */
    protected function likeTerm(string $term): string
    {
        return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term) . '%';
    }

    public function db(): Database
    {
        return $this->db;
    }
}
