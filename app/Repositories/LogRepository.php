<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Paginator;

/**
 * Read access to the four log tables plus the retention cleanup used by cron.
 */
final class LogRepository extends BaseRepository
{
    protected string $table = 'activity_logs';

    /**
     * @param array<string,mixed> $queryParams
     */
    public function paginateActivity(
        int $page,
        int $perPage,
        string $search = '',
        string $module = '',
        string $baseUrl = '',
        array $queryParams = []
    ): Paginator {
        $where  = ['1 = 1'];
        $params = [];
        if ($search !== '') {
            $where[] = '(description LIKE ? OR user_name LIKE ? OR action LIKE ? OR ip_address LIKE ?)';
            $term    = $this->likeTerm($search);
            $params  = array_merge($params, [$term, $term, $term, $term]);
        }
        if ($module !== '') {
            $where[]  = 'module = ?';
            $params[] = $module;
        }
        $whereSql = implode(' AND ', $where);

        return $this->paginateQuery(
            'SELECT * FROM activity_logs WHERE ' . $whereSql . ' ORDER BY id DESC',
            'SELECT COUNT(*) FROM activity_logs WHERE ' . $whereSql,
            $params,
            $page,
            $perPage,
            $baseUrl,
            $queryParams
        );
    }

    /**
     * @param array<string,mixed> $queryParams
     */
    public function paginateApi(
        int $page,
        int $perPage,
        string $search = '',
        string $result = '',
        string $baseUrl = '',
        array $queryParams = []
    ): Paginator {
        $where  = ['1 = 1'];
        $params = [];
        if ($search !== '') {
            $where[] = '(l.endpoint LIKE ? OR l.error LIKE ? OR l.request_summary LIKE ?)';
            $term    = $this->likeTerm($search);
            $params  = array_merge($params, [$term, $term, $term]);
        }
        if ($result === 'success') {
            $where[] = 'l.success = 1';
        } elseif ($result === 'failed') {
            $where[] = 'l.success = 0';
        }
        $whereSql = implode(' AND ', $where);

        return $this->paginateQuery(
            'SELECT l.*, s.name AS server_name FROM api_logs l LEFT JOIN servers s ON s.id = l.server_id
             WHERE ' . $whereSql . ' ORDER BY l.id DESC',
            'SELECT COUNT(*) FROM api_logs l WHERE ' . $whereSql,
            $params,
            $page,
            $perPage,
            $baseUrl,
            $queryParams
        );
    }

    /**
     * @param array<string,mixed> $queryParams
     */
    public function paginateWebhooks(
        int $page,
        int $perPage,
        string $gateway = '',
        string $baseUrl = '',
        array $queryParams = []
    ): Paginator {
        $where  = ['1 = 1'];
        $params = [];
        if ($gateway !== '') {
            $where[]  = 'gateway = ?';
            $params[] = $gateway;
        }
        $whereSql = implode(' AND ', $where);

        return $this->paginateQuery(
            'SELECT * FROM webhook_logs WHERE ' . $whereSql . ' ORDER BY id DESC',
            'SELECT COUNT(*) FROM webhook_logs WHERE ' . $whereSql,
            $params,
            $page,
            $perPage,
            $baseUrl,
            $queryParams
        );
    }

    /**
     * @param array<string,mixed> $queryParams
     */
    public function paginateCron(int $page, int $perPage, string $job = '', string $baseUrl = '', array $queryParams = []): Paginator
    {
        $where  = ['1 = 1'];
        $params = [];
        if ($job !== '') {
            $where[]  = 'job = ?';
            $params[] = $job;
        }
        $whereSql = implode(' AND ', $where);

        return $this->paginateQuery(
            'SELECT * FROM cron_logs WHERE ' . $whereSql . ' ORDER BY id DESC',
            'SELECT COUNT(*) FROM cron_logs WHERE ' . $whereSql,
            $params,
            $page,
            $perPage,
            $baseUrl,
            $queryParams
        );
    }

    /** @return array<string,mixed>|null */
    public function findApiLog(int $id): ?array
    {
        return $this->db->selectOne('SELECT * FROM api_logs WHERE id = ? LIMIT 1', [$id]);
    }

    /** @return array<string,mixed>|null */
    public function findWebhookLog(int $id): ?array
    {
        return $this->db->selectOne('SELECT * FROM webhook_logs WHERE id = ? LIMIT 1', [$id]);
    }

    /** @return list<string> */
    public function activityModules(): array
    {
        $rows = $this->db->select('SELECT DISTINCT module FROM activity_logs ORDER BY module');

        return array_map(static fn (array $r): string => (string) $r['module'], $rows);
    }

    /** @return list<string> */
    public function cronJobs(): array
    {
        $rows = $this->db->select('SELECT DISTINCT job FROM cron_logs ORDER BY job');

        return array_map(static fn (array $r): string => (string) $r['job'], $rows);
    }

    /** @return list<array<string,mixed>> */
    public function lastCronRuns(): array
    {
        return $this->db->select(
            'SELECT c.* FROM cron_logs c
             INNER JOIN (SELECT job, MAX(id) AS max_id FROM cron_logs GROUP BY job) latest
               ON latest.max_id = c.id
             ORDER BY c.job'
        );
    }

    /** @return list<array<string,mixed>> */
    public function recentActivity(int $limit = 10): array
    {
        return $this->db->select(
            'SELECT * FROM activity_logs ORDER BY id DESC LIMIT ' . max(1, min(50, $limit))
        );
    }

    /** @return list<array<string,mixed>> */
    public function recentApiFailures(int $limit = 5): array
    {
        return $this->db->select(
            'SELECT l.*, s.name AS server_name FROM api_logs l LEFT JOIN servers s ON s.id = l.server_id
             WHERE l.success = 0 ORDER BY l.id DESC LIMIT ' . max(1, min(50, $limit))
        );
    }

    /**
     * Retention cleanup. Audit logs are kept far longer than API chatter.
     *
     * @return array<string,int> rows removed per table
     */
    public function purge(int $apiDays, int $webhookDays, int $activityDays, int $cronDays): array
    {
        $removed = [];

        $removed['api_logs'] = $this->db->query(
            'DELETE FROM api_logs WHERE created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? DAY)',
            [$apiDays]
        )->rowCount();

        $removed['webhook_logs'] = $this->db->query(
            'DELETE FROM webhook_logs WHERE created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? DAY)',
            [$webhookDays]
        )->rowCount();

        $removed['activity_logs'] = $this->db->query(
            'DELETE FROM activity_logs WHERE created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? DAY)',
            [$activityDays]
        )->rowCount();

        $removed['cron_logs'] = $this->db->query(
            'DELETE FROM cron_logs WHERE created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? DAY)',
            [$cronDays]
        )->rowCount();

        $removed['login_attempts'] = $this->db->query(
            'DELETE FROM login_attempts WHERE created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 DAY)'
        )->rowCount();

        $removed['rate_limits'] = $this->db->query(
            'DELETE FROM rate_limits WHERE expires_at < UTC_TIMESTAMP()'
        )->rowCount();

        $removed['password_resets'] = $this->db->query(
            'DELETE FROM password_resets WHERE expires_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 7 DAY)'
        )->rowCount();

        $removed['email_verifications'] = $this->db->query(
            'DELETE FROM email_verifications WHERE expires_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 DAY) AND verified_at IS NULL'
        )->rowCount();

        return $removed;
    }
}
