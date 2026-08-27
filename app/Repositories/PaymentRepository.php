<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Paginator;

final class PaymentRepository extends BaseRepository
{
    protected string $table = 'payments';

    /**
     * The duplicate-payment guard. A gateway that retries its webhook hits this
     * first and the second delivery becomes a no-op.
     *
     * @return array<string,mixed>|null
     */
    public function findByGatewayTransaction(string $gateway, string $transactionId): ?array
    {
        return $this->db->selectOne(
            'SELECT * FROM payments WHERE gateway = ? AND transaction_id = ? LIMIT 1',
            [$gateway, $transactionId]
        );
    }

    /** @return array<string,mixed>|null */
    public function findDetailed(int $id): ?array
    {
        return $this->db->selectOne(
            'SELECT p.*, i.invoice_number, CONCAT(u.first_name," ",u.last_name) AS customer, u.email
             FROM payments p
             INNER JOIN invoices i ON i.id = p.invoice_id
             INNER JOIN users u ON u.id = p.user_id
             WHERE p.id = ? LIMIT 1',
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
        string $gateway = '',
        string $baseUrl = '',
        array $queryParams = []
    ): Paginator {
        $where  = ['1 = 1'];
        $params = [];

        if ($search !== '') {
            $where[] = '(p.transaction_id LIKE ? OR i.invoice_number LIKE ? OR u.email LIKE ?)';
            $term    = $this->likeTerm($search);
            $params  = array_merge($params, [$term, $term, $term]);
        }
        if ($gateway !== '') {
            $where[]  = 'p.gateway = ?';
            $params[] = $gateway;
        }
        $whereSql = implode(' AND ', $where);

        $select = 'SELECT p.*, i.invoice_number, CONCAT(u.first_name," ",u.last_name) AS customer, u.email
                   FROM payments p
                   INNER JOIN invoices i ON i.id = p.invoice_id
                   INNER JOIN users u ON u.id = p.user_id
                   WHERE ' . $whereSql . ' ORDER BY p.created_at DESC';
        $count  = 'SELECT COUNT(*) FROM payments p
                   INNER JOIN invoices i ON i.id = p.invoice_id
                   INNER JOIN users u ON u.id = p.user_id WHERE ' . $whereSql;

        return $this->paginateQuery($select, $count, $params, $page, $perPage, $baseUrl, $queryParams);
    }

    /** @return list<array<string,mixed>> */
    public function recentForUser(int $userId, int $limit = 5): array
    {
        return $this->db->select(
            'SELECT p.id, p.gateway, p.amount, p.currency, p.status, p.paid_at, i.invoice_number, i.id AS invoice_id
             FROM payments p INNER JOIN invoices i ON i.id = p.invoice_id
             WHERE p.user_id = ? ORDER BY p.created_at DESC LIMIT ' . max(1, min(20, $limit)),
            [$userId]
        );
    }

    /**
     * @param array<string,mixed> $queryParams
     */
    public function paginateForUser(int $userId, int $page, int $perPage, string $baseUrl = '', array $queryParams = []): Paginator
    {
        $select = 'SELECT p.*, i.invoice_number FROM payments p
                   INNER JOIN invoices i ON i.id = p.invoice_id
                   WHERE p.user_id = ? ORDER BY p.created_at DESC';
        $count  = 'SELECT COUNT(*) FROM payments WHERE user_id = ?';

        return $this->paginateQuery($select, $count, [$userId], $page, $perPage, $baseUrl, $queryParams);
    }

    /**
     * Records a transaction attempt. Returns false when the idempotency key was
     * already used, which callers treat as "already handled".
     *
     * @param array<string,mixed> $data
     */
    public function recordTransaction(array $data): bool
    {
        try {
            $this->db->insert('payment_transactions', $data);

            return true;
        } catch (\PDOException $e) {
            // 23000 = integrity constraint violation (duplicate idempotency key)
            if ($e->getCode() === '23000') {
                return false;
            }
            throw $e;
        }
    }

    /** @return array<string,mixed>|null */
    public function findTransactionByKey(string $idempotencyKey): ?array
    {
        return $this->db->selectOne(
            'SELECT * FROM payment_transactions WHERE idempotency_key = ? LIMIT 1',
            [$idempotencyKey]
        );
    }

    /** @return array<string,mixed>|null */
    public function findTransactionByGatewayOrder(string $gateway, string $gatewayOrderId): ?array
    {
        return $this->db->selectOne(
            'SELECT * FROM payment_transactions WHERE gateway = ? AND gateway_order_id = ? ORDER BY id DESC LIMIT 1',
            [$gateway, $gatewayOrderId]
        );
    }

    /** @return list<array<string,mixed>> */
    public function transactionsForInvoice(int $invoiceId): array
    {
        return $this->db->select(
            'SELECT * FROM payment_transactions WHERE invoice_id = ? ORDER BY id DESC LIMIT 50',
            [$invoiceId]
        );
    }

    /** @param array<string,mixed> $data */
    public function createRefund(array $data): int
    {
        return $this->db->insert('refunds', $data);
    }

    /** @return list<array<string,mixed>> */
    public function refundsFor(int $paymentId): array
    {
        return $this->db->select('SELECT * FROM refunds WHERE payment_id = ? ORDER BY id DESC', [$paymentId]);
    }

    /** @return list<array{gateway:string,c:int,total:float}> */
    public function byGateway(int $days = 90): array
    {
        $rows = $this->db->select(
            'SELECT gateway, COUNT(*) AS c, COALESCE(SUM(amount - refunded_amount),0) AS total
             FROM payments
             WHERE status IN ("completed","partially_refunded") AND paid_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? DAY)
             GROUP BY gateway ORDER BY total DESC',
            [$days]
        );

        return array_map(
            static fn (array $r): array => [
                'gateway' => (string) $r['gateway'],
                'c'       => (int) $r['c'],
                'total'   => (float) $r['total'],
            ],
            $rows
        );
    }

    /** @return list<array{d:string,total:float}> */
    public function revenueByDay(int $days = 30): array
    {
        $rows = $this->db->select(
            'SELECT DATE(paid_at) AS d, COALESCE(SUM(amount - refunded_amount),0) AS total
             FROM payments
             WHERE status IN ("completed","partially_refunded") AND paid_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? DAY)
             GROUP BY DATE(paid_at) ORDER BY d',
            [$days]
        );

        return array_map(
            static fn (array $r): array => ['d' => (string) $r['d'], 'total' => (float) $r['total']],
            $rows
        );
    }

    /** @return list<array<string,mixed>> */
    public function report(string $from, string $to, string $gateway = ''): array
    {
        $sql    = 'SELECT p.transaction_id, p.gateway, p.amount, p.refunded_amount, p.currency, p.status, p.paid_at,
                          i.invoice_number, CONCAT(u.first_name," ",u.last_name) AS customer, u.email
                   FROM payments p
                   INNER JOIN invoices i ON i.id = p.invoice_id
                   INNER JOIN users u ON u.id = p.user_id
                   WHERE p.created_at BETWEEN ? AND ?';
        $params = [$from . ' 00:00:00', $to . ' 23:59:59'];
        if ($gateway !== '') {
            $sql     .= ' AND p.gateway = ?';
            $params[] = $gateway;
        }

        return $this->db->select($sql . ' ORDER BY p.created_at DESC', $params);
    }

    /** @return list<string> */
    public function distinctGateways(): array
    {
        $rows = $this->db->select('SELECT DISTINCT gateway FROM payments ORDER BY gateway');

        return array_map(static fn (array $r): string => (string) $r['gateway'], $rows);
    }
}
