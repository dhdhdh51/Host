<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Paginator;

/**
 * Customers and staff live in the same `users` table, separated by `type`.
 */
final class UserRepository extends BaseRepository
{
    protected string $table = 'users';

    /** @return array<string,mixed>|null */
    public function findByEmail(string $email): ?array
    {
        return $this->db->selectOne(
            'SELECT u.*, r.slug AS role_slug FROM users u LEFT JOIN roles r ON r.id = u.role_id WHERE u.email = ? LIMIT 1',
            [strtolower(trim($email))]
        );
    }

    public function emailExists(string $email, int $ignoreId = 0): bool
    {
        $sql    = 'SELECT COUNT(*) FROM users WHERE email = ?';
        $params = [strtolower(trim($email))];
        if ($ignoreId > 0) {
            $sql     .= ' AND id <> ?';
            $params[] = $ignoreId;
        }

        return (int) $this->db->scalar($sql, $params) > 0;
    }

    /** @return array<string,mixed>|null customer joined with their profile */
    public function findCustomerWithProfile(int $id): ?array
    {
        return $this->db->selectOne(
            'SELECT u.*, p.address1, p.address2, p.city, p.state, p.country, p.postcode, p.tax_id,
                    p.currency, p.admin_notes
             FROM users u
             LEFT JOIN customer_profiles p ON p.user_id = u.id
             WHERE u.id = ? AND u.type = "customer" LIMIT 1',
            [$id]
        );
    }

    /**
     * @param array<string,mixed> $profile
     */
    public function upsertProfile(int $userId, array $profile): void
    {
        $existing = $this->db->selectOne('SELECT id FROM customer_profiles WHERE user_id = ? LIMIT 1', [$userId]);
        if ($existing === null) {
            $profile['user_id'] = $userId;
            $this->db->insert('customer_profiles', $profile);

            return;
        }
        $this->db->update('customer_profiles', $profile, 'user_id = :uid', ['uid' => $userId]);
    }

    /**
     * Paginated customer list with search across name/email/company and the
     * aggregate counters shown in the admin table.
     *
     * @param array<string,mixed> $queryParams
     */
    public function paginateCustomers(
        int $page,
        int $perPage,
        string $search = '',
        string $status = '',
        string $baseUrl = '',
        array $queryParams = []
    ): Paginator {
        $where  = ['u.type = "customer"'];
        $params = [];

        if ($search !== '') {
            $where[]  = '(u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ? OR u.company LIKE ? OR CONCAT(u.first_name, " ", u.last_name) LIKE ?)';
            $term     = $this->likeTerm($search);
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
        }
        if ($status !== '' && in_array($status, ['active', 'pending', 'inactive', 'suspended', 'closed'], true)) {
            $where[]  = 'u.status = ?';
            $params[] = $status;
        }

        $whereSql = implode(' AND ', $where);

        $select = 'SELECT u.id, u.first_name, u.last_name, u.email, u.phone, u.company, u.status,
                          u.email_verified_at, u.last_login_at, u.created_at,
                          (SELECT COUNT(*) FROM services s WHERE s.user_id = u.id AND s.status = "active") AS active_services,
                          (SELECT COUNT(*) FROM invoices i WHERE i.user_id = u.id AND i.status IN ("unpaid","overdue","partially_paid")) AS due_invoices,
                          (SELECT COALESCE(SUM(p.amount - p.refunded_amount), 0) FROM payments p WHERE p.user_id = u.id AND p.status IN ("completed","partially_refunded")) AS lifetime_value
                   FROM users u WHERE ' . $whereSql . ' ORDER BY u.created_at DESC';

        $count = 'SELECT COUNT(*) FROM users u WHERE ' . $whereSql;

        return $this->paginateQuery($select, $count, $params, $page, $perPage, $baseUrl, $queryParams);
    }

    /**
     * @param array<string,mixed> $queryParams
     */
    public function paginateStaff(int $page, int $perPage, string $baseUrl = '', array $queryParams = []): Paginator
    {
        $select = 'SELECT u.*, r.name AS role_name, r.slug AS role_slug
                   FROM users u LEFT JOIN roles r ON r.id = u.role_id
                   WHERE u.type IN ("admin","staff") ORDER BY u.created_at ASC';
        $count  = 'SELECT COUNT(*) FROM users WHERE type IN ("admin","staff")';

        return $this->paginateQuery($select, $count, [], $page, $perPage, $baseUrl, $queryParams);
    }

    public function recordLogin(int $userId, string $ip): void
    {
        $this->db->query(
            'UPDATE users SET last_login_at = UTC_TIMESTAMP(), last_login_ip = ?, failed_logins = 0, locked_until = NULL WHERE id = ?',
            [$ip, $userId]
        );
    }

    public function incrementFailedLogins(int $userId, int $maxAttempts, int $lockMinutes): void
    {
        $this->db->query(
            'UPDATE users
             SET failed_logins = failed_logins + 1,
                 locked_until = IF(failed_logins + 1 >= ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL ? MINUTE), locked_until)
             WHERE id = ?',
            [$maxAttempts, $lockMinutes, $userId]
        );
    }

    public function isLocked(array $user): bool
    {
        $until = $user['locked_until'] ?? null;

        return $until !== null && strtotime((string) $until) > time();
    }

    public function markEmailVerified(int $userId): void
    {
        $this->db->query(
            'UPDATE users SET email_verified_at = UTC_TIMESTAMP(), status = IF(status = "pending", "active", status) WHERE id = ?',
            [$userId]
        );
    }

    public function updatePassword(int $userId, string $hash): void
    {
        $this->db->query(
            'UPDATE users SET password = ?, failed_logins = 0, locked_until = NULL WHERE id = ?',
            [$hash, $userId]
        );
    }

    /** @return list<array<string,mixed>> */
    public function staffForAssignment(): array
    {
        return $this->db->select(
            'SELECT id, first_name, last_name FROM users WHERE type IN ("admin","staff") AND status = "active" ORDER BY first_name'
        );
    }

    /** @return list<array<string,mixed>> */
    public function roles(): array
    {
        return $this->db->select('SELECT * FROM roles ORDER BY is_system DESC, name ASC');
    }

    /** @return list<array<string,mixed>> */
    public function permissions(): array
    {
        return $this->db->select('SELECT * FROM permissions ORDER BY group_name, name');
    }

    /** @return list<int> */
    public function rolePermissionIds(int $roleId): array
    {
        $rows = $this->db->select('SELECT permission_id FROM role_permissions WHERE role_id = ?', [$roleId]);

        return array_map(static fn (array $r): int => (int) $r['permission_id'], $rows);
    }

    /** @param list<int> $permissionIds */
    public function syncRolePermissions(int $roleId, array $permissionIds): void
    {
        $this->db->transaction(function () use ($roleId, $permissionIds): void {
            $this->db->delete('role_permissions', 'role_id = ?', [$roleId]);
            foreach (array_unique($permissionIds) as $permissionId) {
                if ($permissionId > 0) {
                    $this->db->query(
                        'INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)',
                        [$roleId, $permissionId]
                    );
                }
            }
        });
    }

    /**
     * Numbers behind the admin dashboard customer cards.
     *
     * @return array{total:int,active:int,pending:int,suspended:int,new_this_month:int}
     */
    public function stats(): array
    {
        $row = $this->db->selectOne(
            'SELECT
                COUNT(*) AS total,
                SUM(status = "active") AS active,
                SUM(status = "pending") AS pending,
                SUM(status = "suspended") AS suspended,
                SUM(created_at >= DATE_FORMAT(UTC_TIMESTAMP(), "%Y-%m-01")) AS new_this_month
             FROM users WHERE type = "customer"'
        ) ?? [];

        return [
            'total'          => (int) ($row['total'] ?? 0),
            'active'         => (int) ($row['active'] ?? 0),
            'pending'        => (int) ($row['pending'] ?? 0),
            'suspended'      => (int) ($row['suspended'] ?? 0),
            'new_this_month' => (int) ($row['new_this_month'] ?? 0),
        ];
    }

    /**
     * New customers per day for the dashboard chart.
     *
     * @return list<array{d:string,c:int}>
     */
    public function signupsByDay(int $days = 30): array
    {
        $rows = $this->db->select(
            'SELECT DATE(created_at) AS d, COUNT(*) AS c
             FROM users
             WHERE type = "customer" AND created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? DAY)
             GROUP BY DATE(created_at) ORDER BY d',
            [$days]
        );

        return array_map(static fn (array $r): array => ['d' => (string) $r['d'], 'c' => (int) $r['c']], $rows);
    }
}
