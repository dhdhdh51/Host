<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Paginator;

final class DomainRepository extends BaseRepository
{
    protected string $table = 'domains';

    /** @return array<string,mixed>|null */
    public function findDetailed(int $id): ?array
    {
        return $this->db->selectOne(
            'SELECT d.*, s.domain AS service_domain, CONCAT(u.first_name," ",u.last_name) AS customer, u.email
             FROM domains d
             LEFT JOIN services s ON s.id = d.service_id
             INNER JOIN users u ON u.id = d.user_id
             WHERE d.id = ? LIMIT 1',
            [$id]
        );
    }

    /** @return array<string,mixed>|null */
    public function findForUser(int $id, int $userId): ?array
    {
        return $this->db->selectOne('SELECT * FROM domains WHERE id = ? AND user_id = ? LIMIT 1', [$id, $userId]);
    }

    public function exists(string $domain, int $ignoreId = 0): bool
    {
        $sql    = 'SELECT COUNT(*) FROM domains WHERE domain = ?';
        $params = [strtolower($domain)];
        if ($ignoreId > 0) {
            $sql     .= ' AND id <> ?';
            $params[] = $ignoreId;
        }

        return (int) $this->db->scalar($sql, $params) > 0;
    }

    /**
     * @param array<string,mixed> $queryParams
     */
    public function paginateAdmin(
        int $page,
        int $perPage,
        string $search = '',
        string $status = '',
        string $baseUrl = '',
        array $queryParams = []
    ): Paginator {
        $where  = ['1 = 1'];
        $params = [];
        if ($search !== '') {
            $where[] = '(d.domain LIKE ? OR u.email LIKE ? OR d.registrar LIKE ?)';
            $term    = $this->likeTerm($search);
            $params  = array_merge($params, [$term, $term, $term]);
        }
        if ($status !== '') {
            $where[]  = 'd.status = ?';
            $params[] = $status;
        }
        $whereSql = implode(' AND ', $where);

        $select = 'SELECT d.*, CONCAT(u.first_name," ",u.last_name) AS customer, u.email
                   FROM domains d INNER JOIN users u ON u.id = d.user_id
                   WHERE ' . $whereSql . ' ORDER BY d.expiry_date IS NULL, d.expiry_date ASC';
        $count  = 'SELECT COUNT(*) FROM domains d INNER JOIN users u ON u.id = d.user_id WHERE ' . $whereSql;

        return $this->paginateQuery($select, $count, $params, $page, $perPage, $baseUrl, $queryParams);
    }

    /**
     * @param array<string,mixed> $queryParams
     */
    public function paginateForUser(int $userId, int $page, int $perPage, string $baseUrl = '', array $queryParams = []): Paginator
    {
        return $this->paginateQuery(
            'SELECT * FROM domains WHERE user_id = ? ORDER BY expiry_date IS NULL, expiry_date ASC',
            'SELECT COUNT(*) FROM domains WHERE user_id = ?',
            [$userId],
            $page,
            $perPage,
            $baseUrl,
            $queryParams
        );
    }

    /** @return list<array<string,mixed>> */
    public function expiringWithin(int $days, int $limit = 100): array
    {
        return $this->db->select(
            'SELECT d.*, u.email, u.first_name FROM domains d INNER JOIN users u ON u.id = d.user_id
             WHERE d.status = "active" AND d.expiry_date = DATE_ADD(UTC_DATE(), INTERVAL ? DAY)
             LIMIT ' . max(1, min(300, $limit)),
            [$days]
        );
    }

    public function markExpired(): int
    {
        return $this->db->query(
            'UPDATE domains SET status = "expired" WHERE status = "active" AND expiry_date < UTC_DATE()'
        )->rowCount();
    }
}
