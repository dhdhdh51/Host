<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Paginator;

final class EmailTemplateRepository extends BaseRepository
{
    protected string $table = 'email_templates';

    /** @return list<array<string,mixed>> */
    public function all(): array
    {
        return $this->db->select('SELECT * FROM email_templates ORDER BY type, name');
    }

    /** @return array<string,mixed>|null */
    public function findByKey(string $key): ?array
    {
        return $this->db->selectOne('SELECT * FROM email_templates WHERE template_key = ? LIMIT 1', [$key]);
    }

    /**
     * Queue rows for the admin mail queue screen.
     *
     * @param array<string,mixed> $queryParams
     */
    public function paginateQueue(int $page, int $perPage, string $status = '', string $baseUrl = '', array $queryParams = []): Paginator
    {
        $where  = ['1 = 1'];
        $params = [];
        if ($status !== '') {
            $where[]  = 'status = ?';
            $params[] = $status;
        }
        $whereSql = implode(' AND ', $where);

        return $this->paginateQuery(
            'SELECT id, to_email, to_name, subject, template_key, status, attempts, last_error, sent_at, created_at
             FROM email_queue WHERE ' . $whereSql . ' ORDER BY id DESC',
            'SELECT COUNT(*) FROM email_queue WHERE ' . $whereSql,
            $params,
            $page,
            $perPage,
            $baseUrl,
            $queryParams
        );
    }

    /** @return array{queued:int,failed:int,sent_today:int} */
    public function queueStats(): array
    {
        $row = $this->db->selectOne(
            'SELECT SUM(status = "queued") AS queued,
                    SUM(status = "failed") AS failed,
                    SUM(status = "sent" AND DATE(sent_at) = UTC_DATE()) AS sent_today
             FROM email_queue'
        ) ?? [];

        return [
            'queued'     => (int) ($row['queued'] ?? 0),
            'failed'     => (int) ($row['failed'] ?? 0),
            'sent_today' => (int) ($row['sent_today'] ?? 0),
        ];
    }

    public function retryFailed(): int
    {
        return $this->db->query(
            'UPDATE email_queue SET status = "queued", attempts = 0, last_error = NULL WHERE status = "failed"'
        )->rowCount();
    }

    public function purgeSent(int $days = 30): int
    {
        return $this->db->query(
            'DELETE FROM email_queue WHERE status = "sent" AND sent_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? DAY)',
            [$days]
        )->rowCount();
    }
}
