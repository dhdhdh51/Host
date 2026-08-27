<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Logger;
use App\Core\Paginator;

/**
 * The provisioning queue.
 *
 * Two guarantees matter here:
 *  1. Enqueueing is idempotent - the unique `idempotency_key` means a repeated
 *     payment callback cannot create a second "create hosting" job.
 *  2. Claiming is atomic - `claim()` uses a conditional UPDATE so two concurrent
 *     workers (overlapping cron runs) never process the same job.
 */
final class ProvisioningRepository extends BaseRepository
{
    protected string $table = 'provisioning_jobs';

    /**
     * @param array<string,mixed> $payload
     * @return int job id (existing id when the key was already queued)
     */
    public function enqueue(
        string $idempotencyKey,
        string $action,
        ?int $serviceId,
        ?int $orderId,
        ?int $serverId,
        array $payload = [],
        int $priority = 5,
        int $maxAttempts = 5,
        ?string $runAt = null
    ): int {
        $existing = $this->db->selectOne(
            'SELECT id FROM provisioning_jobs WHERE idempotency_key = ? LIMIT 1',
            [$idempotencyKey]
        );
        if ($existing !== null) {
            return (int) $existing['id'];
        }

        try {
            return $this->db->insert('provisioning_jobs', [
                'service_id'      => $serviceId,
                'order_id'        => $orderId,
                'server_id'       => $serverId,
                'action'          => $action,
                'status'          => 'queued',
                'idempotency_key' => $idempotencyKey,
                'priority'        => $priority,
                'max_attempts'    => $maxAttempts,
                'run_at'          => $runAt ?? gmdate('Y-m-d H:i:s'),
                'payload'         => $payload === [] ? null : json_encode($payload, JSON_UNESCAPED_SLASHES),
            ]);
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') {
                // Lost a race with a concurrent enqueue: reuse the winner's job.
                $row = $this->db->selectOne('SELECT id FROM provisioning_jobs WHERE idempotency_key = ? LIMIT 1', [$idempotencyKey]);

                return (int) ($row['id'] ?? 0);
            }
            throw $e;
        }
    }

    /**
     * @return list<array<string,mixed>> queued/retrying jobs ready to run
     */
    public function readyJobs(int $limit = 10): array
    {
        return $this->db->select(
            'SELECT * FROM provisioning_jobs
             WHERE status IN ("queued","retrying")
               AND run_at <= UTC_TIMESTAMP()
             ORDER BY priority ASC, id ASC
             LIMIT ' . max(1, min(100, $limit))
        );
    }

    /**
     * Atomically claims a job for this worker. Returns false when another
     * worker got there first.
     */
    public function claim(int $jobId, string $workerId, int $staleMinutes = 20): bool
    {
        $stmt = $this->db->query(
            'UPDATE provisioning_jobs
             SET status = "processing", locked_at = UTC_TIMESTAMP(), locked_by = ?, attempts = attempts + 1
             WHERE id = ?
               AND (
                     status IN ("queued","retrying")
                     OR (status = "processing" AND locked_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? MINUTE))
                   )',
            [$workerId, $jobId, $staleMinutes]
        );

        return $stmt->rowCount() === 1;
    }

    /** @param array<string,mixed> $response */
    public function complete(int $jobId, array $response = []): void
    {
        $this->db->update(
            'provisioning_jobs',
            [
                'status'       => 'completed',
                'completed_at' => gmdate('Y-m-d H:i:s'),
                'locked_by'    => null,
                'locked_at'    => null,
                'last_error'   => null,
                'response'     => $response === [] ? null : json_encode(Logger::redact($response), JSON_UNESCAPED_SLASHES),
            ],
            'id = :jid',
            ['jid' => $jobId]
        );
    }

    /**
     * Marks a job failed or schedules a retry with linear backoff.
     *
     * @param array<string,mixed> $response
     * @return bool true when the job will be retried
     */
    public function fail(int $jobId, string $error, int $backoffSeconds = 300, array $response = []): bool
    {
        $job = $this->find($jobId);
        if ($job === null) {
            return false;
        }

        $attempts    = (int) $job['attempts'];
        $maxAttempts = (int) $job['max_attempts'];
        $willRetry   = $attempts < $maxAttempts;

        $this->db->update(
            'provisioning_jobs',
            [
                'status'     => $willRetry ? 'retrying' : 'failed',
                'last_error' => substr($error, 0, 500),
                'locked_by'  => null,
                'locked_at'  => null,
                'run_at'     => $willRetry
                    ? gmdate('Y-m-d H:i:s', time() + ($backoffSeconds * max(1, $attempts)))
                    : (string) $job['run_at'],
                'response'   => $response === [] ? null : json_encode(Logger::redact($response), JSON_UNESCAPED_SLASHES),
            ],
            'id = :jid',
            ['jid' => $jobId]
        );

        return $willRetry;
    }

    public function requeue(int $jobId): bool
    {
        $stmt = $this->db->query(
            'UPDATE provisioning_jobs
             SET status = "queued", run_at = UTC_TIMESTAMP(), attempts = 0, last_error = NULL,
                 locked_at = NULL, locked_by = NULL
             WHERE id = ? AND status IN ("failed","retrying","cancelled")',
            [$jobId]
        );

        return $stmt->rowCount() === 1;
    }

    public function cancel(int $jobId): bool
    {
        $stmt = $this->db->query(
            'UPDATE provisioning_jobs SET status = "cancelled", locked_at = NULL, locked_by = NULL
             WHERE id = ? AND status IN ("queued","retrying","failed")',
            [$jobId]
        );

        return $stmt->rowCount() === 1;
    }

    /**
     * Releases jobs whose worker died mid-run so they are retried instead of
     * sitting in `processing` forever.
     */
    public function releaseStale(int $minutes = 20): int
    {
        $stmt = $this->db->query(
            'UPDATE provisioning_jobs
             SET status = "retrying", locked_at = NULL, locked_by = NULL,
                 last_error = CONCAT("Worker did not finish; released after ", ?, " minutes")
             WHERE status = "processing" AND locked_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? MINUTE)',
            [$minutes, $minutes]
        );

        return $stmt->rowCount();
    }

    /** @return array<string,mixed>|null */
    public function findDetailed(int $id): ?array
    {
        return $this->db->selectOne(
            'SELECT j.*, s.domain, s.status AS service_status, srv.name AS server_name,
                    o.order_number, CONCAT(u.first_name," ",u.last_name) AS customer
             FROM provisioning_jobs j
             LEFT JOIN services s ON s.id = j.service_id
             LEFT JOIN servers srv ON srv.id = j.server_id
             LEFT JOIN orders o ON o.id = j.order_id
             LEFT JOIN users u ON u.id = s.user_id
             WHERE j.id = ? LIMIT 1',
            [$id]
        );
    }

    /**
     * @param array<string,mixed> $queryParams
     */
    public function paginateAdmin(
        int $page,
        int $perPage,
        string $status = '',
        string $baseUrl = '',
        array $queryParams = []
    ): Paginator {
        $where  = ['1 = 1'];
        $params = [];
        if ($status !== '') {
            $where[]  = 'j.status = ?';
            $params[] = $status;
        }
        $whereSql = implode(' AND ', $where);

        $select = 'SELECT j.*, s.domain, srv.name AS server_name, o.order_number
                   FROM provisioning_jobs j
                   LEFT JOIN services s ON s.id = j.service_id
                   LEFT JOIN servers srv ON srv.id = j.server_id
                   LEFT JOIN orders o ON o.id = j.order_id
                   WHERE ' . $whereSql . '
                   ORDER BY FIELD(j.status,"failed","retrying","processing","queued","completed","cancelled"), j.id DESC';
        $count  = 'SELECT COUNT(*) FROM provisioning_jobs j WHERE ' . $whereSql;

        return $this->paginateQuery($select, $count, $params, $page, $perPage, $baseUrl, $queryParams);
    }

    /** @return array{queued:int,processing:int,failed:int,retrying:int,completed:int} */
    public function stats(): array
    {
        $row = $this->db->selectOne(
            'SELECT
               SUM(status = "queued") AS queued,
               SUM(status = "processing") AS processing,
               SUM(status = "failed") AS failed,
               SUM(status = "retrying") AS retrying,
               SUM(status = "completed") AS completed
             FROM provisioning_jobs'
        ) ?? [];

        return [
            'queued'     => (int) ($row['queued'] ?? 0),
            'processing' => (int) ($row['processing'] ?? 0),
            'failed'     => (int) ($row['failed'] ?? 0),
            'retrying'   => (int) ($row['retrying'] ?? 0),
            'completed'  => (int) ($row['completed'] ?? 0),
        ];
    }

    /** @return list<array<string,mixed>> */
    public function forService(int $serviceId, int $limit = 20): array
    {
        return $this->db->select(
            'SELECT * FROM provisioning_jobs WHERE service_id = ? ORDER BY id DESC LIMIT ' . max(1, min(100, $limit)),
            [$serviceId]
        );
    }
}
