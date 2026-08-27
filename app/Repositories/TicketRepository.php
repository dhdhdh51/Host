<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Paginator;

final class TicketRepository extends BaseRepository
{
    protected string $table = 'tickets';

    /** @return list<array<string,mixed>> */
    public function departments(bool $publicOnly = false): array
    {
        $sql = 'SELECT * FROM ticket_departments WHERE status = "active"';
        if ($publicOnly) {
            $sql .= ' AND is_public = 1';
        }

        return $this->db->select($sql . ' ORDER BY sort_order, name');
    }

    /** @return array<string,mixed>|null */
    public function findDetailed(int $id): ?array
    {
        return $this->db->selectOne(
            'SELECT t.*, d.name AS department_name, s.domain AS service_domain,
                    u.first_name, u.last_name, u.email AS customer_email,
                    CONCAT(a.first_name, " ", a.last_name) AS assignee_name
             FROM tickets t
             LEFT JOIN ticket_departments d ON d.id = t.department_id
             LEFT JOIN services s ON s.id = t.service_id
             INNER JOIN users u ON u.id = t.user_id
             LEFT JOIN users a ON a.id = t.assigned_to
             WHERE t.id = ? LIMIT 1',
            [$id]
        );
    }

    /** @return array<string,mixed>|null */
    public function findForUser(int $id, int $userId): ?array
    {
        $ticket = $this->findDetailed($id);

        return ($ticket !== null && (int) $ticket['user_id'] === $userId) ? $ticket : null;
    }

    /**
     * @param bool $includeInternal staff view includes internal notes
     * @return list<array<string,mixed>>
     */
    public function messages(int $ticketId, bool $includeInternal = false): array
    {
        $sql = 'SELECT m.*, CONCAT(u.first_name," ",u.last_name) AS user_full_name
                FROM ticket_messages m LEFT JOIN users u ON u.id = m.user_id
                WHERE m.ticket_id = ?';
        if (!$includeInternal) {
            $sql .= ' AND m.is_internal = 0';
        }
        $messages = $this->db->select($sql . ' ORDER BY m.id ASC', [$ticketId]);

        if ($messages === []) {
            return [];
        }

        $ids = array_map(static fn (array $m): int => (int) $m['id'], $messages);
        [$in, $params] = $this->inClause('message_id', $ids);
        $attachments   = $this->db->select('SELECT * FROM ticket_attachments WHERE ' . $in, $params);

        $byMessage = [];
        foreach ($attachments as $attachment) {
            $byMessage[(int) $attachment['message_id']][] = $attachment;
        }
        foreach ($messages as &$message) {
            $message['attachments'] = $byMessage[(int) $message['id']] ?? [];
        }
        unset($message);

        return $messages;
    }

    /** @param array<string,mixed> $data */
    public function addMessage(array $data): int
    {
        return $this->db->insert('ticket_messages', $data);
    }

    /** @param array<string,mixed> $data */
    public function addAttachment(array $data): int
    {
        return $this->db->insert('ticket_attachments', $data);
    }

    /** @return array<string,mixed>|null */
    public function findAttachment(int $id): ?array
    {
        return $this->db->selectOne(
            'SELECT a.*, t.user_id FROM ticket_attachments a
             INNER JOIN tickets t ON t.id = a.ticket_id
             WHERE a.id = ? LIMIT 1',
            [$id]
        );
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
        array $queryParams = [],
        int $departmentId = 0,
        int $assignedTo = 0
    ): Paginator {
        $where  = ['1 = 1'];
        $params = [];

        if ($search !== '') {
            $where[] = '(t.ticket_number LIKE ? OR t.subject LIKE ? OR u.email LIKE ?)';
            $term    = $this->likeTerm($search);
            $params  = array_merge($params, [$term, $term, $term]);
        }
        if ($status !== '') {
            if ($status === 'awaiting_staff') {
                $where[] = 't.status IN ("open","customer_reply")';
            } else {
                $where[]  = 't.status = ?';
                $params[] = $status;
            }
        }
        if ($departmentId > 0) {
            $where[]  = 't.department_id = ?';
            $params[] = $departmentId;
        }
        if ($assignedTo > 0) {
            $where[]  = 't.assigned_to = ?';
            $params[] = $assignedTo;
        }
        $whereSql = implode(' AND ', $where);

        $select = 'SELECT t.*, d.name AS department_name, u.first_name, u.last_name, u.email,
                          CONCAT(a.first_name," ",a.last_name) AS assignee_name
                   FROM tickets t
                   LEFT JOIN ticket_departments d ON d.id = t.department_id
                   INNER JOIN users u ON u.id = t.user_id
                   LEFT JOIN users a ON a.id = t.assigned_to
                   WHERE ' . $whereSql . '
                   ORDER BY FIELD(t.status,"customer_reply","open","pending","staff_reply","closed"),
                            FIELD(t.priority,"urgent","high","medium","low"), t.updated_at DESC';
        $count  = 'SELECT COUNT(*) FROM tickets t INNER JOIN users u ON u.id = t.user_id WHERE ' . $whereSql;

        return $this->paginateQuery($select, $count, $params, $page, $perPage, $baseUrl, $queryParams);
    }

    /**
     * @param array<string,mixed> $queryParams
     */
    public function paginateForUser(
        int $userId,
        int $page,
        int $perPage,
        string $status = '',
        string $baseUrl = '',
        array $queryParams = []
    ): Paginator {
        $where  = ['t.user_id = ?'];
        $params = [$userId];
        if ($status !== '') {
            $where[]  = 't.status = ?';
            $params[] = $status;
        }
        $whereSql = implode(' AND ', $where);

        $select = 'SELECT t.*, d.name AS department_name FROM tickets t
                   LEFT JOIN ticket_departments d ON d.id = t.department_id
                   WHERE ' . $whereSql . ' ORDER BY t.updated_at DESC';
        $count  = 'SELECT COUNT(*) FROM tickets t WHERE ' . $whereSql;

        return $this->paginateQuery($select, $count, $params, $page, $perPage, $baseUrl, $queryParams);
    }

    /** @return list<array<string,mixed>> */
    public function recentForUser(int $userId, int $limit = 5): array
    {
        return $this->db->select(
            'SELECT id, ticket_number, subject, status, priority, updated_at FROM tickets
             WHERE user_id = ? ORDER BY updated_at DESC LIMIT ' . max(1, min(20, $limit)),
            [$userId]
        );
    }

    /** @return array{open:int,awaiting_staff:int,closed_today:int,unassigned:int} */
    public function stats(): array
    {
        $row = $this->db->selectOne(
            'SELECT
                SUM(status <> "closed") AS open,
                SUM(status IN ("open","customer_reply")) AS awaiting_staff,
                SUM(status = "closed" AND DATE(closed_at) = UTC_DATE()) AS closed_today,
                SUM(status <> "closed" AND assigned_to IS NULL) AS unassigned
             FROM tickets'
        ) ?? [];

        return [
            'open'           => (int) ($row['open'] ?? 0),
            'awaiting_staff' => (int) ($row['awaiting_staff'] ?? 0),
            'closed_today'   => (int) ($row['closed_today'] ?? 0),
            'unassigned'     => (int) ($row['unassigned'] ?? 0),
        ];
    }

    /** @return list<array<string,mixed>> */
    public function staleAnswered(int $days, int $limit = 100): array
    {
        return $this->db->select(
            'SELECT id, ticket_number, user_id FROM tickets
             WHERE status = "staff_reply" AND last_reply_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? DAY)
             LIMIT ' . max(1, min(300, $limit)),
            [$days]
        );
    }

    public function touchReply(int $ticketId, string $status, string $by): void
    {
        $this->db->update(
            'tickets',
            [
                'status'        => $status,
                'last_reply_at' => gmdate('Y-m-d H:i:s'),
                'last_reply_by' => $by,
                'closed_at'     => $status === 'closed' ? gmdate('Y-m-d H:i:s') : null,
            ],
            'id = :tid',
            ['tid' => $ticketId]
        );
    }
}
