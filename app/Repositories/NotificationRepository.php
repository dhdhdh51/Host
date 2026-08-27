<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Paginator;

final class NotificationRepository extends BaseRepository
{
    protected string $table = 'notifications';

    /** @return list<array<string,mixed>> */
    public function latestForUser(int $userId, int $limit = 8): array
    {
        return $this->db->select(
            'SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT ' . max(1, min(50, $limit)),
            [$userId]
        );
    }

    public function unreadCount(int $userId): int
    {
        return (int) $this->db->scalar(
            'SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0',
            [$userId]
        );
    }

    /**
     * @param array<string,mixed> $queryParams
     */
    public function paginateForUser(int $userId, int $page, int $perPage, string $baseUrl = '', array $queryParams = []): Paginator
    {
        return $this->paginateQuery(
            'SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC',
            'SELECT COUNT(*) FROM notifications WHERE user_id = ?',
            [$userId],
            $page,
            $perPage,
            $baseUrl,
            $queryParams
        );
    }

    public function markRead(int $id, int $userId): void
    {
        $this->db->query(
            'UPDATE notifications SET is_read = 1, read_at = UTC_TIMESTAMP() WHERE id = ? AND user_id = ? AND is_read = 0',
            [$id, $userId]
        );
    }

    public function markAllRead(int $userId): int
    {
        $stmt = $this->db->query(
            'UPDATE notifications SET is_read = 1, read_at = UTC_TIMESTAMP() WHERE user_id = ? AND is_read = 0',
            [$userId]
        );

        return $stmt->rowCount();
    }

    public function purgeOlderThan(int $days): int
    {
        $stmt = $this->db->query(
            'DELETE FROM notifications WHERE is_read = 1 AND created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? DAY)',
            [$days]
        );

        return $stmt->rowCount();
    }
}
