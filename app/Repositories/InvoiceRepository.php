<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Paginator;

final class InvoiceRepository extends BaseRepository
{
    protected string $table = 'invoices';

    /** @return array<string,mixed>|null */
    public function findDetailed(int $id): ?array
    {
        return $this->db->selectOne(
            'SELECT i.*, u.first_name, u.last_name, u.email, u.phone, u.company,
                    p.address1, p.address2, p.city, p.state, p.country, p.postcode, p.tax_id,
                    o.order_number
             FROM invoices i
             INNER JOIN users u ON u.id = i.user_id
             LEFT JOIN customer_profiles p ON p.user_id = u.id
             LEFT JOIN orders o ON o.id = i.order_id
             WHERE i.id = ? LIMIT 1',
            [$id]
        );
    }

    /** @return array<string,mixed>|null */
    public function findForUser(int $id, int $userId): ?array
    {
        $invoice = $this->findDetailed($id);

        return ($invoice !== null && (int) $invoice['user_id'] === $userId) ? $invoice : null;
    }

    /** @return list<array<string,mixed>> */
    public function items(int $invoiceId): array
    {
        return $this->db->select(
            'SELECT ii.*, s.domain FROM invoice_items ii
             LEFT JOIN services s ON s.id = ii.service_id
             WHERE ii.invoice_id = ? ORDER BY ii.id',
            [$invoiceId]
        );
    }

    /** @param array<string,mixed> $data */
    public function addItem(array $data): int
    {
        return $this->db->insert('invoice_items', $data);
    }

    /** @return list<array<string,mixed>> */
    public function payments(int $invoiceId): array
    {
        return $this->db->select(
            'SELECT p.*, CONCAT(u.first_name," ",u.last_name) AS recorded_by_name
             FROM payments p LEFT JOIN users u ON u.id = p.recorded_by
             WHERE p.invoice_id = ? ORDER BY p.id',
            [$invoiceId]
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
        array $queryParams = []
    ): Paginator {
        $where  = ['1 = 1'];
        $params = [];

        if ($search !== '') {
            $where[] = '(i.invoice_number LIKE ? OR u.email LIKE ? OR CONCAT(u.first_name," ",u.last_name) LIKE ? OR i.transaction_id LIKE ?)';
            $term    = $this->likeTerm($search);
            $params  = array_merge($params, [$term, $term, $term, $term]);
        }
        if ($status !== '') {
            $where[]  = 'i.status = ?';
            $params[] = $status;
        }
        $whereSql = implode(' AND ', $where);

        $select = 'SELECT i.*, u.first_name, u.last_name, u.email
                   FROM invoices i INNER JOIN users u ON u.id = i.user_id
                   WHERE ' . $whereSql . ' ORDER BY i.created_at DESC';
        $count  = 'SELECT COUNT(*) FROM invoices i INNER JOIN users u ON u.id = i.user_id WHERE ' . $whereSql;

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
        $where  = ['user_id = ?', 'status <> "draft"'];
        $params = [$userId];
        if ($status !== '') {
            $where[]  = 'status = ?';
            $params[] = $status;
        }
        $whereSql = implode(' AND ', $where);

        $select = 'SELECT * FROM invoices WHERE ' . $whereSql . ' ORDER BY created_at DESC';
        $count  = 'SELECT COUNT(*) FROM invoices WHERE ' . $whereSql;

        return $this->paginateQuery($select, $count, $params, $page, $perPage, $baseUrl, $queryParams);
    }

    /** @return list<array<string,mixed>> */
    public function recentForUser(int $userId, int $limit = 5): array
    {
        return $this->db->select(
            'SELECT id, invoice_number, status, total, currency, due_date, created_at FROM invoices
             WHERE user_id = ? AND status <> "draft" ORDER BY created_at DESC LIMIT ' . max(1, min(20, $limit)),
            [$userId]
        );
    }

    /** @return list<array<string,mixed>> */
    public function unpaidForUser(int $userId): array
    {
        return $this->db->select(
            'SELECT id, invoice_number, total, balance, currency, due_date, status FROM invoices
             WHERE user_id = ? AND status IN ("unpaid","overdue","partially_paid") ORDER BY due_date',
            [$userId]
        );
    }

    /**
     * Invoices needing a reminder N days before the due date.
     *
     * `reminders_sent` is the guard that stops the same reminder going twice.
     *
     * @return list<array<string,mixed>>
     */
    public function dueForReminder(int $daysBefore, int $reminderIndex, int $limit = 200): array
    {
        return $this->db->select(
            'SELECT i.*, u.email, u.first_name, u.last_name
             FROM invoices i INNER JOIN users u ON u.id = i.user_id
             WHERE i.status IN ("unpaid","partially_paid")
               AND i.due_date = DATE_ADD(UTC_DATE(), INTERVAL ? DAY)
               AND i.reminders_sent < ?
             ORDER BY i.due_date
             LIMIT ' . max(1, min(500, $limit)),
            [$daysBefore, $reminderIndex]
        );
    }

    /** @return list<array<string,mixed>> */
    public function dueForOverdueFlag(int $daysAfter, int $limit = 200): array
    {
        return $this->db->select(
            'SELECT i.*, u.email, u.first_name, u.last_name
             FROM invoices i INNER JOIN users u ON u.id = i.user_id
             WHERE i.status IN ("unpaid","partially_paid")
               AND i.due_date < DATE_SUB(UTC_DATE(), INTERVAL ? DAY)
             LIMIT ' . max(1, min(500, $limit)),
            [max(0, $daysAfter - 1)]
        );
    }

    public function markOverdue(int $invoiceId): void
    {
        $this->db->query(
            'UPDATE invoices SET status = "overdue" WHERE id = ? AND status IN ("unpaid","partially_paid")',
            [$invoiceId]
        );
    }

    public function incrementReminder(int $invoiceId): void
    {
        $this->db->query(
            'UPDATE invoices SET reminders_sent = reminders_sent + 1, last_reminder_at = UTC_TIMESTAMP() WHERE id = ?',
            [$invoiceId]
        );
    }

    /**
     * @return array{unpaid:int,overdue:int,paid_this_month:float,outstanding:float,revenue_this_month:float,revenue_last_month:float}
     */
    public function stats(): array
    {
        $row = $this->db->selectOne(
            'SELECT
               SUM(status IN ("unpaid","partially_paid")) AS unpaid,
               SUM(status = "overdue") AS overdue,
               COALESCE(SUM(CASE WHEN status IN ("unpaid","overdue","partially_paid") THEN balance ELSE 0 END), 0) AS outstanding
             FROM invoices'
        ) ?? [];

        $revenue = $this->db->selectOne(
            'SELECT
               COALESCE(SUM(CASE WHEN paid_at >= DATE_FORMAT(UTC_TIMESTAMP(), "%Y-%m-01") THEN amount - refunded_amount ELSE 0 END), 0) AS this_month,
               COALESCE(SUM(CASE WHEN paid_at >= DATE_FORMAT(DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 MONTH), "%Y-%m-01")
                                  AND paid_at <  DATE_FORMAT(UTC_TIMESTAMP(), "%Y-%m-01") THEN amount - refunded_amount ELSE 0 END), 0) AS last_month
             FROM payments WHERE status IN ("completed","partially_refunded")'
        ) ?? [];

        return [
            'unpaid'             => (int) ($row['unpaid'] ?? 0),
            'overdue'            => (int) ($row['overdue'] ?? 0),
            'outstanding'        => (float) ($row['outstanding'] ?? 0),
            'paid_this_month'    => (float) ($revenue['this_month'] ?? 0),
            'revenue_this_month' => (float) ($revenue['this_month'] ?? 0),
            'revenue_last_month' => (float) ($revenue['last_month'] ?? 0),
        ];
    }

    /** @return list<array<string,mixed>> */
    public function report(string $from, string $to, string $status = ''): array
    {
        $sql    = 'SELECT i.invoice_number, i.issue_date, i.due_date, i.status, i.subtotal, i.tax, i.discount,
                          i.total, i.paid_amount, i.balance, i.currency,
                          CONCAT(u.first_name," ",u.last_name) AS customer, u.email
                   FROM invoices i INNER JOIN users u ON u.id = i.user_id
                   WHERE i.issue_date BETWEEN ? AND ?';
        $params = [$from, $to];
        if ($status !== '') {
            $sql     .= ' AND i.status = ?';
            $params[] = $status;
        }

        return $this->db->select($sql . ' ORDER BY i.issue_date DESC, i.id DESC', $params);
    }
}
