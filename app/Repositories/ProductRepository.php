<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Paginator;

/**
 * Hosting products, their categories and per-cycle pricing.
 *
 * Prices are only ever read from here - never from a form field - so a customer
 * cannot influence what they are charged.
 */
final class ProductRepository extends BaseRepository
{
    protected string $table = 'products';

    /** @return list<array<string,mixed>> */
    public function categories(bool $onlyActive = true): array
    {
        $sql = 'SELECT * FROM product_categories';
        if ($onlyActive) {
            $sql .= ' WHERE status = "active"';
        }

        return $this->db->select($sql . ' ORDER BY sort_order, name');
    }

    /** @return array<string,mixed>|null */
    public function findCategory(int $id): ?array
    {
        return $this->db->selectOne('SELECT * FROM product_categories WHERE id = ? LIMIT 1', [$id]);
    }

    /** @param array<string,mixed> $data */
    public function createCategory(array $data): int
    {
        return $this->db->insert('product_categories', $data);
    }

    /** @param array<string,mixed> $data */
    public function updateCategory(int $id, array $data): int
    {
        return $this->db->update('product_categories', $data, 'id = :cid', ['cid' => $id]);
    }

    public function deleteCategory(int $id): int
    {
        return $this->db->delete('product_categories', 'id = ?', [$id]);
    }

    public function categoryHasProducts(int $id): bool
    {
        return (int) $this->db->scalar('SELECT COUNT(*) FROM products WHERE category_id = ?', [$id]) > 0;
    }

    /**
     * Public catalogue: active products with their enabled prices.
     *
     * @return list<array<string,mixed>>
     */
    public function activeWithPricing(?int $categoryId = null): array
    {
        $sql    = 'SELECT p.*, c.name AS category_name, c.slug AS category_slug
                   FROM products p
                   LEFT JOIN product_categories c ON c.id = p.category_id
                   WHERE p.status = "active"';
        $params = [];
        if ($categoryId !== null && $categoryId > 0) {
            $sql     .= ' AND p.category_id = ?';
            $params[] = $categoryId;
        }
        $sql .= ' ORDER BY p.sort_order, p.name';

        $products = $this->db->select($sql, $params);
        if ($products === []) {
            return [];
        }

        $ids = array_map(static fn (array $p): int => (int) $p['id'], $products);
        [$in, $inParams] = $this->inClause('product_id', $ids);
        $prices = $this->db->select(
            'SELECT * FROM product_pricing WHERE ' . $in . ' AND enabled = 1 ORDER BY FIELD(cycle, "monthly","quarterly","semiannually","annually","biennially","onetime")',
            $inParams
        );

        $byProduct = [];
        foreach ($prices as $price) {
            $byProduct[(int) $price['product_id']][] = $price;
        }

        foreach ($products as &$product) {
            $product['pricing'] = $byProduct[(int) $product['id']] ?? [];
        }
        unset($product);

        return $products;
    }

    /** @return array<string,mixed>|null */
    public function findWithPricing(int $id): ?array
    {
        $product = $this->db->selectOne(
            'SELECT p.*, c.name AS category_name, s.name AS server_name
             FROM products p
             LEFT JOIN product_categories c ON c.id = p.category_id
             LEFT JOIN servers s ON s.id = p.server_id
             WHERE p.id = ? LIMIT 1',
            [$id]
        );
        if ($product === null) {
            return null;
        }
        $product['pricing'] = $this->pricingFor($id);

        return $product;
    }

    /** @return array<string,mixed>|null */
    public function findBySlug(string $slug): ?array
    {
        $product = $this->db->selectOne(
            'SELECT p.*, c.name AS category_name FROM products p
             LEFT JOIN product_categories c ON c.id = p.category_id
             WHERE p.slug = ? AND p.status = "active" LIMIT 1',
            [$slug]
        );
        if ($product === null) {
            return null;
        }
        $product['pricing'] = $this->pricingFor((int) $product['id'], true);

        return $product;
    }

    /** @return list<array<string,mixed>> */
    public function pricingFor(int $productId, bool $onlyEnabled = false): array
    {
        $sql = 'SELECT * FROM product_pricing WHERE product_id = ?';
        if ($onlyEnabled) {
            $sql .= ' AND enabled = 1';
        }
        $sql .= ' ORDER BY FIELD(cycle, "monthly","quarterly","semiannually","annually","biennially","onetime")';

        return $this->db->select($sql, [$productId]);
    }

    /**
     * Authoritative price lookup used by the cart and by renewal invoicing.
     *
     * @return array{price:float,setup_fee:float}|null
     */
    public function priceFor(int $productId, string $cycle): ?array
    {
        $row = $this->db->selectOne(
            'SELECT price, setup_fee FROM product_pricing WHERE product_id = ? AND cycle = ? AND enabled = 1 LIMIT 1',
            [$productId, $cycle]
        );
        if ($row === null) {
            return null;
        }

        return ['price' => (float) $row['price'], 'setup_fee' => (float) $row['setup_fee']];
    }

    /**
     * Replaces the price table for a product.
     *
     * @param array<string,array{price:float,setup_fee:float,enabled:bool}> $rows keyed by cycle
     */
    public function savePricing(int $productId, array $rows): void
    {
        $this->db->transaction(function () use ($productId, $rows): void {
            foreach ($rows as $cycle => $row) {
                if (!array_key_exists($cycle, billing_cycles())) {
                    continue;
                }
                $this->db->upsert(
                    'product_pricing',
                    [
                        'product_id' => $productId,
                        'cycle'      => $cycle,
                        'price'      => number_format($row['price'], 2, '.', ''),
                        'setup_fee'  => number_format($row['setup_fee'], 2, '.', ''),
                        'enabled'    => $row['enabled'] ? 1 : 0,
                    ],
                    ['price', 'setup_fee', 'enabled']
                );
            }
        });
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
            $where[]  = '(p.name LIKE ? OR p.cyberpanel_package LIKE ?)';
            $term     = $this->likeTerm($search);
            $params[] = $term;
            $params[] = $term;
        }
        if (in_array($status, ['active', 'hidden', 'retired'], true)) {
            $where[]  = 'p.status = ?';
            $params[] = $status;
        }
        $whereSql = implode(' AND ', $where);

        $select = 'SELECT p.*, c.name AS category_name, s.name AS server_name,
                          (SELECT MIN(pp.price) FROM product_pricing pp WHERE pp.product_id = p.id AND pp.enabled = 1) AS min_price,
                          (SELECT COUNT(*) FROM services sv WHERE sv.product_id = p.id AND sv.status IN ("active","suspended")) AS active_services
                   FROM products p
                   LEFT JOIN product_categories c ON c.id = p.category_id
                   LEFT JOIN servers s ON s.id = p.server_id
                   WHERE ' . $whereSql . ' ORDER BY p.sort_order, p.name';
        $count  = 'SELECT COUNT(*) FROM products p WHERE ' . $whereSql;

        return $this->paginateQuery($select, $count, $params, $page, $perPage, $baseUrl, $queryParams);
    }

    public function slugExists(string $slug, int $ignoreId = 0): bool
    {
        $sql    = 'SELECT COUNT(*) FROM products WHERE slug = ?';
        $params = [$slug];
        if ($ignoreId > 0) {
            $sql     .= ' AND id <> ?';
            $params[] = $ignoreId;
        }

        return (int) $this->db->scalar($sql, $params) > 0;
    }

    public function incrementSold(int $productId): void
    {
        $this->db->query('UPDATE products SET sold_count = sold_count + 1 WHERE id = ?', [$productId]);
    }

    public function hasStock(array $product): bool
    {
        $limit = (int) ($product['stock_limit'] ?? -1);
        if ($limit < 0) {
            return true;
        }
        $used = (int) $this->db->scalar(
            'SELECT COUNT(*) FROM services WHERE product_id = ? AND status IN ("pending","provisioning","active","suspended")',
            [(int) $product['id']]
        );

        return $used < $limit;
    }

    /** @return list<array<string,mixed>> */
    public function selectList(): array
    {
        return $this->db->select('SELECT id, name, status FROM products ORDER BY name');
    }

    /**
     * Sales per product for the reports screen.
     *
     * @return list<array<string,mixed>>
     */
    public function salesReport(string $from, string $to): array
    {
        return $this->db->select(
            'SELECT p.id, p.name,
                    COUNT(oi.id) AS orders,
                    COALESCE(SUM(oi.total), 0) AS revenue
             FROM order_items oi
             INNER JOIN orders o ON o.id = oi.order_id
             LEFT JOIN products p ON p.id = oi.product_id
             WHERE o.status IN ("paid","processing","active") AND o.created_at BETWEEN ? AND ?
             GROUP BY p.id, p.name
             ORDER BY revenue DESC',
            [$from . ' 00:00:00', $to . ' 23:59:59']
        );
    }
}
