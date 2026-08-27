<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Paginator;

final class CouponRepository extends BaseRepository
{
    protected string $table = 'coupons';

    /** @return array<string,mixed>|null */
    public function findByCode(string $code): ?array
    {
        return $this->db->selectOne('SELECT * FROM coupons WHERE code = ? LIMIT 1', [strtoupper(trim($code))]);
    }

    public function codeExists(string $code, int $ignoreId = 0): bool
    {
        $sql    = 'SELECT COUNT(*) FROM coupons WHERE code = ?';
        $params = [strtoupper(trim($code))];
        if ($ignoreId > 0) {
            $sql     .= ' AND id <> ?';
            $params[] = $ignoreId;
        }

        return (int) $this->db->scalar($sql, $params) > 0;
    }

    /** @return list<int> */
    public function productIds(int $couponId): array
    {
        $rows = $this->db->select('SELECT product_id FROM coupon_products WHERE coupon_id = ?', [$couponId]);

        return array_map(static fn (array $r): int => (int) $r['product_id'], $rows);
    }

    /** @param list<int> $productIds */
    public function syncProducts(int $couponId, array $productIds): void
    {
        $this->db->transaction(function () use ($couponId, $productIds): void {
            $this->db->delete('coupon_products', 'coupon_id = ?', [$couponId]);
            foreach (array_unique($productIds) as $productId) {
                if ($productId > 0) {
                    $this->db->query(
                        'INSERT IGNORE INTO coupon_products (coupon_id, product_id) VALUES (?, ?)',
                        [$couponId, $productId]
                    );
                }
            }
        });
    }

    public function usageByUser(int $couponId, int $userId): int
    {
        return (int) $this->db->scalar(
            'SELECT COUNT(*) FROM coupon_usages WHERE coupon_id = ? AND user_id = ?',
            [$couponId, $userId]
        );
    }

    /**
     * Records redemption and bumps the global counter in one statement each, so
     * two simultaneous checkouts cannot both consume the final use.
     */
    public function recordUsage(int $couponId, int $userId, int $orderId, float $discount): void
    {
        $this->db->query(
            'INSERT IGNORE INTO coupon_usages (coupon_id, user_id, order_id, discount_amount) VALUES (?, ?, ?, ?)',
            [$couponId, $userId, $orderId, number_format($discount, 2, '.', '')]
        );
        $this->db->query('UPDATE coupons SET used_count = used_count + 1 WHERE id = ?', [$couponId]);
    }

    public function userHasOrders(int $userId): bool
    {
        return (int) $this->db->scalar(
            'SELECT COUNT(*) FROM orders WHERE user_id = ? AND status NOT IN ("cancelled","failed")',
            [$userId]
        ) > 0;
    }

    /**
     * @param array<string,mixed> $queryParams
     */
    public function paginateAdmin(int $page, int $perPage, string $search = '', string $baseUrl = '', array $queryParams = []): Paginator
    {
        $where  = ['1 = 1'];
        $params = [];
        if ($search !== '') {
            $where[]  = '(code LIKE ? OR description LIKE ?)';
            $term     = $this->likeTerm($search);
            $params   = array_merge($params, [$term, $term]);
        }
        $whereSql = implode(' AND ', $where);

        $select = 'SELECT * FROM coupons WHERE ' . $whereSql . ' ORDER BY created_at DESC';
        $count  = 'SELECT COUNT(*) FROM coupons WHERE ' . $whereSql;

        return $this->paginateQuery($select, $count, $params, $page, $perPage, $baseUrl, $queryParams);
    }

    /** @return list<array<string,mixed>> */
    public function usages(int $couponId, int $limit = 50): array
    {
        return $this->db->select(
            'SELECT cu.*, o.order_number, CONCAT(u.first_name," ",u.last_name) AS customer, u.email
             FROM coupon_usages cu
             LEFT JOIN orders o ON o.id = cu.order_id
             INNER JOIN users u ON u.id = cu.user_id
             WHERE cu.coupon_id = ? ORDER BY cu.id DESC LIMIT ' . max(1, min(200, $limit)),
            [$couponId]
        );
    }
}
