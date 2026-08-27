<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Paginator;

/**
 * Hosting services: the record of what a customer actually owns.
 */
final class ServiceRepository extends BaseRepository
{
    protected string $table = 'services';

    /** @return array<string,mixed>|null */
    public function findDetailed(int $id): ?array
    {
        return $this->db->selectOne(
            'SELECT s.*, p.name AS product_name, p.cyberpanel_package AS product_package, p.disk_limit, p.bandwidth_limit,
                    p.email_accounts, p.databases_limit, p.ftp_accounts, p.domains_limit, p.ssl_included,
                    srv.name AS server_name, srv.hostname AS server_hostname, srv.ip_address AS server_ip,
                    srv.panel_url, srv.nameserver1, srv.nameserver2, srv.nameserver3, srv.nameserver4,
                    u.first_name, u.last_name, u.email AS customer_email
             FROM services s
             LEFT JOIN products p ON p.id = s.product_id
             LEFT JOIN servers srv ON srv.id = s.server_id
             INNER JOIN users u ON u.id = s.user_id
             WHERE s.id = ? LIMIT 1',
            [$id]
        );
    }

    /** @return array<string,mixed>|null */
    public function findForUser(int $id, int $userId): ?array
    {
        $service = $this->findDetailed($id);

        return ($service !== null && (int) $service['user_id'] === $userId) ? $service : null;
    }

    public function domainInUse(string $domain, int $ignoreId = 0): bool
    {
        $sql    = 'SELECT COUNT(*) FROM services WHERE domain = ? AND status NOT IN ("terminated","cancelled")';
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
        array $queryParams = [],
        int $serverId = 0,
        int $productId = 0
    ): Paginator {
        $where  = ['1 = 1'];
        $params = [];

        if ($search !== '') {
            $where[] = '(s.domain LIKE ? OR s.username LIKE ? OR u.email LIKE ? OR CONCAT(u.first_name," ",u.last_name) LIKE ?)';
            $term    = $this->likeTerm($search);
            $params  = array_merge($params, [$term, $term, $term, $term]);
        }
        if ($status !== '') {
            $where[]  = 's.status = ?';
            $params[] = $status;
        }
        if ($serverId > 0) {
            $where[]  = 's.server_id = ?';
            $params[] = $serverId;
        }
        if ($productId > 0) {
            $where[]  = 's.product_id = ?';
            $params[] = $productId;
        }
        $whereSql = implode(' AND ', $where);

        $select = 'SELECT s.*, p.name AS product_name, srv.name AS server_name,
                          u.first_name, u.last_name, u.email AS customer_email
                   FROM services s
                   LEFT JOIN products p ON p.id = s.product_id
                   LEFT JOIN servers srv ON srv.id = s.server_id
                   INNER JOIN users u ON u.id = s.user_id
                   WHERE ' . $whereSql . ' ORDER BY s.created_at DESC';
        $count  = 'SELECT COUNT(*) FROM services s INNER JOIN users u ON u.id = s.user_id WHERE ' . $whereSql;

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
        $where  = ['s.user_id = ?'];
        $params = [$userId];
        if ($status !== '') {
            $where[]  = 's.status = ?';
            $params[] = $status;
        }
        $whereSql = implode(' AND ', $where);

        $select = 'SELECT s.*, p.name AS product_name, srv.panel_url
                   FROM services s
                   LEFT JOIN products p ON p.id = s.product_id
                   LEFT JOIN servers srv ON srv.id = s.server_id
                   WHERE ' . $whereSql . ' ORDER BY FIELD(s.status,"active","provisioning","pending","suspended","failed","cancelled","terminated"), s.next_due_date';
        $count  = 'SELECT COUNT(*) FROM services s WHERE ' . $whereSql;

        return $this->paginateQuery($select, $count, $params, $page, $perPage, $baseUrl, $queryParams);
    }

    /** @return list<array<string,mixed>> */
    public function recentForUser(int $userId, int $limit = 5): array
    {
        return $this->db->select(
            'SELECT s.id, s.domain, s.status, s.next_due_date, s.amount, s.currency, p.name AS product_name
             FROM services s LEFT JOIN products p ON p.id = s.product_id
             WHERE s.user_id = ?
             ORDER BY s.created_at DESC LIMIT ' . max(1, min(20, $limit)),
            [$userId]
        );
    }

    /** @return list<array<string,mixed>> */
    public function activeForUser(int $userId): array
    {
        return $this->db->select(
            'SELECT id, domain, status FROM services WHERE user_id = ? AND status IN ("active","suspended","provisioning")
             ORDER BY domain',
            [$userId]
        );
    }

    /** @return list<array<string,mixed>> */
    public function upcomingRenewalsForUser(int $userId, int $days = 30): array
    {
        return $this->db->select(
            'SELECT s.id, s.domain, s.next_due_date, s.amount, s.currency, s.billing_cycle, p.name AS product_name
             FROM services s LEFT JOIN products p ON p.id = s.product_id
             WHERE s.user_id = ? AND s.status IN ("active","suspended")
               AND s.next_due_date IS NOT NULL
               AND s.next_due_date <= DATE_ADD(UTC_DATE(), INTERVAL ? DAY)
             ORDER BY s.next_due_date LIMIT 10',
            [$userId, $days]
        );
    }

    /**
     * Services whose renewal invoice is due to be generated.
     *
     * Excludes any service that already has an unpaid renewal invoice covering
     * the current period, which is what makes the billing cron idempotent.
     *
     * @return list<array<string,mixed>>
     */
    public function dueForRenewalInvoice(int $daysAhead, int $limit = 100): array
    {
        return $this->db->select(
            'SELECT s.*, p.name AS product_name, u.email
             FROM services s
             LEFT JOIN products p ON p.id = s.product_id
             INNER JOIN users u ON u.id = s.user_id
             WHERE s.status IN ("active","suspended")
               AND s.auto_renew = 1
               AND s.billing_cycle <> "onetime"
               AND s.next_due_date IS NOT NULL
               AND s.next_due_date <= DATE_ADD(UTC_DATE(), INTERVAL ? DAY)
               AND NOT EXISTS (
                   SELECT 1 FROM invoice_items ii
                   INNER JOIN invoices i ON i.id = ii.invoice_id
                   WHERE ii.service_id = s.id
                     AND i.status IN ("draft","unpaid","partially_paid","overdue")
                     AND ii.period_start = s.next_due_date
               )
             ORDER BY s.next_due_date
             LIMIT ' . max(1, min(500, $limit)),
            [$daysAhead]
        );
    }

    /**
     * Active services with an invoice overdue by more than $days.
     *
     * @return list<array<string,mixed>>
     */
    public function dueForSuspension(int $days, int $limit = 100): array
    {
        return $this->db->select(
            'SELECT DISTINCT s.*, i.id AS invoice_id, i.invoice_number, i.due_date
             FROM services s
             INNER JOIN invoice_items ii ON ii.service_id = s.id
             INNER JOIN invoices i ON i.id = ii.invoice_id
             WHERE s.status = "active"
               AND i.status IN ("unpaid","overdue","partially_paid")
               AND i.due_date < DATE_SUB(UTC_DATE(), INTERVAL ? DAY)
             ORDER BY i.due_date
             LIMIT ' . max(1, min(500, $limit)),
            [$days]
        );
    }

    /**
     * Suspended services whose invoice is overdue by more than $days.
     *
     * @return list<array<string,mixed>>
     */
    public function dueForTermination(int $days, int $limit = 50): array
    {
        return $this->db->select(
            'SELECT DISTINCT s.*, i.id AS invoice_id, i.invoice_number, i.due_date
             FROM services s
             INNER JOIN invoice_items ii ON ii.service_id = s.id
             INNER JOIN invoices i ON i.id = ii.invoice_id
             WHERE s.status = "suspended"
               AND i.status IN ("unpaid","overdue","partially_paid")
               AND i.due_date < DATE_SUB(UTC_DATE(), INTERVAL ? DAY)
             ORDER BY i.due_date
             LIMIT ' . max(1, min(200, $limit)),
            [$days]
        );
    }

    /**
     * Services expiring soon, for the notification cron.
     *
     * @return list<array<string,mixed>>
     */
    public function expiringWithin(int $days, int $limit = 200): array
    {
        return $this->db->select(
            'SELECT s.*, u.email, u.first_name, u.last_name, p.name AS product_name
             FROM services s
             INNER JOIN users u ON u.id = s.user_id
             LEFT JOIN products p ON p.id = s.product_id
             WHERE s.status = "active"
               AND s.next_due_date IS NOT NULL
               AND s.next_due_date = DATE_ADD(UTC_DATE(), INTERVAL ? DAY)
             LIMIT ' . max(1, min(500, $limit)),
            [$days]
        );
    }

    /**
     * Unpaid invoices belonging to a suspended service, used to decide whether
     * a payment should trigger automatic reactivation.
     */
    public function hasOutstandingInvoices(int $serviceId): bool
    {
        return (int) $this->db->scalar(
            'SELECT COUNT(*) FROM invoice_items ii
             INNER JOIN invoices i ON i.id = ii.invoice_id
             WHERE ii.service_id = ? AND i.status IN ("unpaid","overdue","partially_paid")',
            [$serviceId]
        ) > 0;
    }

    /** @return list<array<string,mixed>> */
    public function forInvoice(int $invoiceId): array
    {
        return $this->db->select(
            'SELECT DISTINCT s.* FROM services s
             INNER JOIN invoice_items ii ON ii.service_id = s.id
             WHERE ii.invoice_id = ?',
            [$invoiceId]
        );
    }

    /** @return list<array<string,mixed>> */
    public function logs(int $serviceId, int $limit = 50): array
    {
        return $this->db->select(
            'SELECT sl.*, CONCAT(u.first_name, " ", u.last_name) AS actor
             FROM service_logs sl LEFT JOIN users u ON u.id = sl.user_id
             WHERE sl.service_id = ? ORDER BY sl.id DESC LIMIT ' . max(1, min(200, $limit)),
            [$serviceId]
        );
    }

    /** @return list<array<string,mixed>> */
    public function invoicesFor(int $serviceId, int $limit = 20): array
    {
        return $this->db->select(
            'SELECT DISTINCT i.id, i.invoice_number, i.status, i.total, i.currency, i.due_date, i.paid_at
             FROM invoices i
             INNER JOIN invoice_items ii ON ii.invoice_id = i.id
             WHERE ii.service_id = ? ORDER BY i.id DESC LIMIT ' . max(1, min(100, $limit)),
            [$serviceId]
        );
    }

    /**
     * @return array{total:int,active:int,pending:int,suspended:int,terminated:int,failed:int,provisioning:int}
     */
    public function stats(): array
    {
        $row = $this->db->selectOne(
            'SELECT COUNT(*) AS total,
                SUM(status = "active") AS active,
                SUM(status = "pending") AS pending,
                SUM(status = "suspended") AS suspended,
                SUM(status = "terminated") AS terminated,
                SUM(status = "failed" OR provisioning_status = "failed") AS failed,
                SUM(status = "provisioning") AS provisioning
             FROM services'
        ) ?? [];

        return [
            'total'        => (int) ($row['total'] ?? 0),
            'active'       => (int) ($row['active'] ?? 0),
            'pending'      => (int) ($row['pending'] ?? 0),
            'suspended'    => (int) ($row['suspended'] ?? 0),
            'terminated'   => (int) ($row['terminated'] ?? 0),
            'failed'       => (int) ($row['failed'] ?? 0),
            'provisioning' => (int) ($row['provisioning'] ?? 0),
        ];
    }

    /**
     * @return array{active:int,pending_orders:int,unpaid_invoices:int,total_paid:float,open_tickets:int,renewals:int}
     */
    public function customerDashboardStats(int $userId): array
    {
        $row = $this->db->selectOne(
            'SELECT
               (SELECT COUNT(*) FROM services WHERE user_id = ? AND status = "active") AS active,
               (SELECT COUNT(*) FROM orders WHERE user_id = ? AND status IN ("pending","awaiting_payment","processing")) AS pending_orders,
               (SELECT COUNT(*) FROM invoices WHERE user_id = ? AND status IN ("unpaid","overdue","partially_paid")) AS unpaid_invoices,
               (SELECT COALESCE(SUM(amount - refunded_amount),0) FROM payments WHERE user_id = ? AND status IN ("completed","partially_refunded")) AS total_paid,
               (SELECT COUNT(*) FROM tickets WHERE user_id = ? AND status <> "closed") AS open_tickets,
               (SELECT COUNT(*) FROM services WHERE user_id = ? AND status IN ("active","suspended")
                  AND next_due_date IS NOT NULL AND next_due_date <= DATE_ADD(UTC_DATE(), INTERVAL 30 DAY)) AS renewals',
            [$userId, $userId, $userId, $userId, $userId, $userId]
        ) ?? [];

        return [
            'active'          => (int) ($row['active'] ?? 0),
            'pending_orders'  => (int) ($row['pending_orders'] ?? 0),
            'unpaid_invoices' => (int) ($row['unpaid_invoices'] ?? 0),
            'total_paid'      => (float) ($row['total_paid'] ?? 0),
            'open_tickets'    => (int) ($row['open_tickets'] ?? 0),
            'renewals'        => (int) ($row['renewals'] ?? 0),
        ];
    }

    /** @return list<array<string,mixed>> */
    public function report(string $status, string $from, string $to): array
    {
        $sql    = 'SELECT s.domain, s.status, s.billing_cycle, s.amount, s.currency, s.registration_date,
                          s.next_due_date, p.name AS product_name, srv.name AS server_name,
                          CONCAT(u.first_name," ",u.last_name) AS customer, u.email
                   FROM services s
                   LEFT JOIN products p ON p.id = s.product_id
                   LEFT JOIN servers srv ON srv.id = s.server_id
                   INNER JOIN users u ON u.id = s.user_id
                   WHERE s.created_at BETWEEN ? AND ?';
        $params = [$from . ' 00:00:00', $to . ' 23:59:59'];
        if ($status !== '') {
            $sql     .= ' AND s.status = ?';
            $params[] = $status;
        }

        return $this->db->select($sql . ' ORDER BY s.created_at DESC', $params);
    }

    /** @return list<array{d:string,c:int}> */
    public function createdByDay(int $days = 30): array
    {
        $rows = $this->db->select(
            'SELECT DATE(created_at) AS d, COUNT(*) AS c FROM services
             WHERE created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? DAY)
             GROUP BY DATE(created_at) ORDER BY d',
            [$days]
        );

        return array_map(static fn (array $r): array => ['d' => (string) $r['d'], 'c' => (int) $r['c']], $rows);
    }
}
