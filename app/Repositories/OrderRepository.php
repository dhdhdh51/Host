<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Paginator;

final class OrderRepository extends BaseRepository
{
    protected string $table = 'orders';

    /** @return array<string,mixed>|null */
    public function findWithCustomer(int $id): ?array
    {
        return $this->db->selectOne(
            'SELECT o.*, u.first_name, u.last_name, u.email, u.phone, u.company
             FROM orders o INNER JOIN users u ON u.id = o.user_id
             WHERE o.id = ? LIMIT 1',
            [$id]
        );
    }

    /** @return array<string,mixed>|null */
    public function findForUser(int $id, int $userId): ?array
    {
        return $this->db->selectOne('SELECT * FROM orders WHERE id = ? AND user_id = ? LIMIT 1', [$id, $userId]);
    }

    /** @return list<array<string,mixed>> */
    public function items(int $orderId): array
    {
        return $this->db->select(
            'SELECT oi.*, p.name AS product_name, p.slug AS product_slug, s.status AS service_status, s.id AS svc_id
             FROM order_items oi
             LEFT JOIN products p ON p.id = oi.product_id
             LEFT JOIN services s ON s.id = oi.service_id
             WHERE oi.order_id = ? ORDER BY oi.id',
            [$orderId]
        );
    }

    /** @param array<string,mixed> $data */
    public function addItem(array $data): int
    {
        return $this->db->insert('order_items', $data);
    }

    public function linkItemService(int $itemId, int $serviceId): void
    {
        $this->db->update('order_items', ['service_id' => $serviceId], 'id = :iid', ['iid' => $itemId]);
    }

    /** @return array<string,mixed>|null */
    public function invoiceFor(int $orderId): ?array
    {
        return $this->db->selectOne(
            'SELECT * FROM invoices WHERE order_id = ? ORDER BY id DESC LIMIT 1',
            [$orderId]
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
            $where[]  = '(o.order_number LIKE ? OR u.email LIKE ? OR CONCAT(u.first_name," ",u.last_name) LIKE ?
                          OR EXISTS (SELECT 1 FROM order_items oi WHERE oi.order_id = o.id AND oi.domain LIKE ?))';
            $term     = $this->likeTerm($search);
            $params   = array_merge($params, [$term, $term, $term, $term]);
        }
        if ($status !== '') {
            $where[]  = 'o.status = ?';
            $params[] = $status;
        }
        $whereSql = implode(' AND ', $where);

        $select = 'SELECT o.*, u.first_name, u.last_name, u.email,
                          (SELECT GROUP_CONCAT(oi.domain SEPARATOR ", ") FROM order_items oi WHERE oi.order_id = o.id) AS domains,
                          (SELECT i.id FROM invoices i WHERE i.order_id = o.id ORDER BY i.id DESC LIMIT 1) AS invoice_id,
                          (SELECT i.invoice_number FROM invoices i WHERE i.order_id = o.id ORDER BY i.id DESC LIMIT 1) AS invoice_number
                   FROM orders o INNER JOIN users u ON u.id = o.user_id
                   WHERE ' . $whereSql . ' ORDER BY o.created_at DESC';
        $count  = 'SELECT COUNT(*) FROM orders o INNER JOIN users u ON u.id = o.user_id WHERE ' . $whereSql;

        return $this->paginateQuery($select, $count, $params, $page, $perPage, $baseUrl, $queryParams);
    }

    /**
     * @param array<string,mixed> $queryParams
     */
    public function paginateForUser(int $userId, int $page, int $perPage, string $baseUrl = '', array $queryParams = []): Paginator
    {
        $select = 'SELECT o.*,
                          (SELECT GROUP_CONCAT(oi.domain SEPARATOR ", ") FROM order_items oi WHERE oi.order_id = o.id) AS domains,
                          (SELECT i.id FROM invoices i WHERE i.order_id = o.id ORDER BY i.id DESC LIMIT 1) AS invoice_id
                   FROM orders o WHERE o.user_id = ? ORDER BY o.created_at DESC';
        $count  = 'SELECT COUNT(*) FROM orders WHERE user_id = ?';

        return $this->paginateQuery($select, $count, [$userId], $page, $perPage, $baseUrl, $queryParams);
    }

    /** @return list<array<string,mixed>> */
    public function recentForUser(int $userId, int $limit = 5): array
    {
        return $this->db->select(
            'SELECT id, order_number, status, total, currency, created_at FROM orders
             WHERE user_id = ? ORDER BY created_at DESC LIMIT ' . max(1, min(20, $limit)),
            [$userId]
        );
    }

    public function markPaid(int $orderId, string $paymentMethod): void
    {
        $this->db->query(
            'UPDATE orders SET status = "paid", payment_method = ?, paid_at = COALESCE(paid_at, UTC_TIMESTAMP())
             WHERE id = ? AND status IN ("pending","awaiting_payment","fraud_review")',
            [$paymentMethod, $orderId]
        );
    }

    public function setStatus(int $orderId, string $status): void
    {
        $this->db->update('orders', ['status' => $status], 'id = :oid', ['oid' => $orderId]);
    }

    public function setProvisioningStatus(int $orderId, string $status): void
    {
        $this->db->update('orders', ['provisioning_status' => $status], 'id = :oid', ['oid' => $orderId]);
    }

    /**
     * @return array{pending:int,awaiting_payment:int,paid:int,processing:int,active:int,fraud_review:int,failed:int,today:int}
     */
    public function stats(): array
    {
        $row = $this->db->selectOne(
            'SELECT
                SUM(status = "pending") AS pending,
                SUM(status = "awaiting_payment") AS awaiting_payment,
                SUM(status = "paid") AS paid,
                SUM(status = "processing") AS processing,
                SUM(status = "active") AS active,
                SUM(status = "fraud_review") AS fraud_review,
                SUM(status = "failed") AS failed,
                SUM(DATE(created_at) = UTC_DATE()) AS today
             FROM orders'
        ) ?? [];

        return [
            'pending'          => (int) ($row['pending'] ?? 0),
            'awaiting_payment' => (int) ($row['awaiting_payment'] ?? 0),
            'paid'             => (int) ($row['paid'] ?? 0),
            'processing'       => (int) ($row['processing'] ?? 0),
            'active'           => (int) ($row['active'] ?? 0),
            'fraud_review'     => (int) ($row['fraud_review'] ?? 0),
            'failed'           => (int) ($row['failed'] ?? 0),
            'today'            => (int) ($row['today'] ?? 0),
        ];
    }

    /** @return list<array{d:string,c:int,total:float}> */
    public function ordersByDay(int $days = 30): array
    {
        $rows = $this->db->select(
            'SELECT DATE(created_at) AS d, COUNT(*) AS c, COALESCE(SUM(total),0) AS total
             FROM orders WHERE created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? DAY)
             GROUP BY DATE(created_at) ORDER BY d',
            [$days]
        );

        return array_map(
            static fn (array $r): array => ['d' => (string) $r['d'], 'c' => (int) $r['c'], 'total' => (float) $r['total']],
            $rows
        );
    }

    /** @return list<array<string,mixed>> */
    public function report(string $from, string $to, string $status = ''): array
    {
        $sql    = 'SELECT o.order_number, o.created_at, o.status, o.total, o.currency, o.payment_method,
                          CONCAT(u.first_name, " ", u.last_name) AS customer, u.email
                   FROM orders o INNER JOIN users u ON u.id = o.user_id
                   WHERE o.created_at BETWEEN ? AND ?';
        $params = [$from . ' 00:00:00', $to . ' 23:59:59'];
        if ($status !== '') {
            $sql     .= ' AND o.status = ?';
            $params[] = $status;
        }

        return $this->db->select($sql . ' ORDER BY o.created_at DESC', $params);
    }
}
