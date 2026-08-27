<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Response;
use App\Repositories\ProductRepository;
use App\Repositories\ServerRepository;
use App\Services\AuditLogger;
use App\Services\SettingService;

final class ProductController extends Controller
{
    public function index(): Response
    {
        $params   = $this->listParams();
        $products = new ProductRepository();

        $paginator = $products->paginateAdmin(
            $params['page'],
            $params['perPage'],
            $params['search'],
            $params['status'],
            '/admin/products',
            ['q' => $params['search'], 'status' => $params['status']]
        );

        return $this->view('admin/products/index', [
            'layout'    => 'admin',
            'metaTitle' => 'Products',
            'paginator' => $paginator,
            'search'    => $params['search'],
            'status'    => $params['status'],
        ]);
    }

    public function create(): Response
    {
        return $this->view('admin/products/form', [
            'layout'     => 'admin',
            'metaTitle'  => 'New product',
            'product'    => null,
            'pricing'    => [],
            'categories' => (new ProductRepository())->categories(false),
            'servers'    => (new ServerRepository())->selectList(),
            'cycles'     => billing_cycles(),
        ]);
    }

    public function edit(): Response
    {
        $id      = $this->request->routeInt('id');
        $products = new ProductRepository();
        $product = $products->findWithPricing($id);

        if ($product === null) {
            $this->notFound('That product could not be found.');
        }

        $pricing = [];
        foreach ($product['pricing'] as $row) {
            $pricing[(string) $row['cycle']] = $row;
        }

        return $this->view('admin/products/form', [
            'layout'     => 'admin',
            'metaTitle'  => (string) $product['name'],
            'product'    => $product,
            'pricing'    => $pricing,
            'categories' => $products->categories(false),
            'servers'    => (new ServerRepository())->selectList(),
            'cycles'     => billing_cycles(),
        ]);
    }

    public function store(): Response
    {
        $data = $this->productInput();
        $products = new ProductRepository();

        $slug = $this->uniqueSlug((string) $data['name'], 0);

        $productId = $products->create($this->productRow($data, $slug));
        $products->savePricing($productId, $this->pricingInput());

        AuditLogger::log(
            'product.created',
            'products',
            sprintf('Product "%s" created (package %s)', (string) $data['name'], (string) ($data['cyberpanel_package'] ?? 'none')),
            'product',
            $productId
        );

        return $this->success('Product created. Review its pricing before publishing.', '/admin/products/' . $productId);
    }

    public function update(): Response
    {
        $id       = $this->request->routeInt('id');
        $products = new ProductRepository();

        if ($products->find($id) === null) {
            $this->notFound('That product could not be found.');
        }

        $data = $this->productInput();
        $slug = $this->uniqueSlug((string) $data['name'], $id);

        $products->update($id, $this->productRow($data, $slug));
        $products->savePricing($id, $this->pricingInput());

        AuditLogger::log('product.updated', 'products', sprintf('Product "%s" updated', (string) $data['name']), 'product', $id);

        return $this->success('Product saved.', '/admin/products/' . $id);
    }

    public function destroy(): Response
    {
        $id       = $this->request->routeInt('id');
        $products = new ProductRepository();
        $product  = $products->find($id);

        if ($product === null) {
            $this->notFound('That product could not be found.');
        }

        // Products with live services are retired, never deleted: deleting would
        // orphan the billing history those services depend on.
        $liveServices = (int) $products->db()->scalar(
            'SELECT COUNT(*) FROM services WHERE product_id = ? AND status IN ("pending","provisioning","active","suspended")',
            [$id]
        );

        if ($liveServices > 0) {
            $products->update($id, ['status' => 'retired']);
            AuditLogger::log(
                'product.retired',
                'products',
                sprintf('Product "%s" retired (%d live service(s) still attached)', (string) $product['name'], $liveServices),
                'product',
                $id
            );

            return $this->success(
                sprintf(
                    'This product has %d live service(s), so it has been retired instead of deleted. '
                    . 'It is hidden from the store and existing services keep billing normally.',
                    $liveServices
                ),
                '/admin/products'
            );
        }

        $products->delete($id);
        AuditLogger::log('product.deleted', 'products', sprintf('Product "%s" deleted', (string) $product['name']), 'product', $id);

        return $this->success('Product deleted.', '/admin/products');
    }

    // -----------------------------------------------------------------------
    // Categories
    // -----------------------------------------------------------------------

    public function categories(): Response
    {
        return $this->view('admin/products/categories', [
            'layout'     => 'admin',
            'metaTitle'  => 'Product categories',
            'categories' => (new ProductRepository())->categories(false),
        ]);
    }

    public function saveCategory(): Response
    {
        $data = $this->validate([
            'id'          => 'integer',
            'name'        => 'required|max:120',
            'description' => 'max:1000',
            'status'      => 'required|in:active,hidden',
            'sort_order'  => 'integer',
        ]);

        $products = new ProductRepository();
        $id       = (int) ($data['id'] ?? 0);

        $row = [
            'name'        => (string) $data['name'],
            'slug'        => $this->slugify((string) $data['name']),
            'description' => ($data['description'] ?? '') !== '' ? (string) $data['description'] : null,
            'status'      => (string) $data['status'],
            'sort_order'  => (int) ($data['sort_order'] ?? 0),
        ];

        if ($id > 0) {
            $products->updateCategory($id, $row);
            AuditLogger::log('category.updated', 'products', 'Category updated: ' . (string) $data['name'], 'category', $id);

            return $this->success('Category updated.', '/admin/categories');
        }

        $newId = $products->createCategory($row);
        AuditLogger::log('category.created', 'products', 'Category created: ' . (string) $data['name'], 'category', $newId);

        return $this->success('Category created.', '/admin/categories');
    }

    public function deleteCategory(): Response
    {
        $id       = $this->request->routeInt('id');
        $products = new ProductRepository();

        if ($products->findCategory($id) === null) {
            $this->notFound('That category could not be found.');
        }
        if ($products->categoryHasProducts($id)) {
            return $this->error('Move or delete the products in this category first.', '/admin/categories');
        }

        $products->deleteCategory($id);
        AuditLogger::log('category.deleted', 'products', 'Category deleted', 'category', $id);

        return $this->success('Category deleted.', '/admin/categories');
    }

    // -----------------------------------------------------------------------

    /**
     * @return array<string,mixed>
     */
    private function productInput(): array
    {
        return $this->validate([
            'name'               => 'required|max:150',
            'category_id'        => 'integer',
            'server_id'          => 'integer',
            'short_description'  => 'max:255',
            'description'        => 'max:20000',
            'status'             => 'required|in:active,hidden,retired',
            'cyberpanel_package' => 'max:120',
            'php_selection'      => 'max:20',
            'disk_limit'         => 'max:40',
            'bandwidth_limit'    => 'max:40',
            'email_accounts'     => 'max:40',
            'databases_limit'    => 'max:40',
            'ftp_accounts'       => 'max:40',
            'domains_limit'      => 'max:40',
            'subdomains_limit'   => 'max:40',
            'setup_fee'          => 'decimal',
            'trial_days'         => 'integer',
            'stock_limit'        => 'integer',
            'sort_order'         => 'integer',
        ], ['cyberpanel_package' => 'CyberPanel package']);
    }

    /**
     * @param  array<string,mixed> $data
     * @return array<string,mixed>
     */
    private function productRow(array $data, string $slug): array
    {
        return [
            'name'               => (string) $data['name'],
            'slug'               => $slug,
            'category_id'        => (int) ($data['category_id'] ?? 0) > 0 ? (int) $data['category_id'] : null,
            'server_id'          => (int) ($data['server_id'] ?? 0) > 0 ? (int) $data['server_id'] : null,
            'short_description'  => ($data['short_description'] ?? '') !== '' ? (string) $data['short_description'] : null,
            'description'        => ($data['description'] ?? '') !== '' ? (string) $data['description'] : null,
            'status'             => (string) $data['status'],
            'cyberpanel_package' => ($data['cyberpanel_package'] ?? '') !== '' ? trim((string) $data['cyberpanel_package']) : null,
            'php_selection'      => ($data['php_selection'] ?? '') !== ''
                ? (string) $data['php_selection']
                : (string) SettingService::get('cyberpanel.default_php', 'PHP 8.2'),
            'disk_limit'         => ($data['disk_limit'] ?? '') !== '' ? (string) $data['disk_limit'] : null,
            'bandwidth_limit'    => ($data['bandwidth_limit'] ?? '') !== '' ? (string) $data['bandwidth_limit'] : null,
            'email_accounts'     => ($data['email_accounts'] ?? '') !== '' ? (string) $data['email_accounts'] : null,
            'databases_limit'    => ($data['databases_limit'] ?? '') !== '' ? (string) $data['databases_limit'] : null,
            'ftp_accounts'       => ($data['ftp_accounts'] ?? '') !== '' ? (string) $data['ftp_accounts'] : null,
            'domains_limit'      => ($data['domains_limit'] ?? '') !== '' ? (string) $data['domains_limit'] : null,
            'subdomains_limit'   => ($data['subdomains_limit'] ?? '') !== '' ? (string) $data['subdomains_limit'] : null,
            'ssl_included'       => $this->request->bool('ssl_included') ? 1 : 0,
            'auto_provision'     => $this->request->bool('auto_provision') ? 1 : 0,
            'requires_domain'    => $this->request->bool('requires_domain') ? 1 : 0,
            'taxable'            => $this->request->bool('taxable') ? 1 : 0,
            'is_featured'        => $this->request->bool('is_featured') ? 1 : 0,
            'setup_fee'          => number_format(round((float) ($data['setup_fee'] ?? 0), 2), 2, '.', ''),
            'trial_days'         => max(0, (int) ($data['trial_days'] ?? 0)),
            'stock_limit'        => (int) ($data['stock_limit'] ?? -1),
            'sort_order'         => max(0, (int) ($data['sort_order'] ?? 0)),
        ];
    }

    /**
     * Reads the per-cycle price grid from the form.
     *
     * @return array<string,array{price:float,setup_fee:float,enabled:bool}>
     */
    private function pricingInput(): array
    {
        $rows = [];
        foreach (array_keys(billing_cycles()) as $cycle) {
            $price = $this->request->float('price_' . $cycle, 0.0);
            $setup = $this->request->float('setup_' . $cycle, 0.0);
            $on    = $this->request->bool('enabled_' . $cycle);

            $rows[$cycle] = [
                'price'     => max(0.0, round($price, 2)),
                'setup_fee' => max(0.0, round($setup, 2)),
                // A cycle with no price is never sellable, whatever the checkbox says.
                'enabled'   => $on && $price >= 0,
            ];
        }

        return $rows;
    }

    private function uniqueSlug(string $name, int $ignoreId): string
    {
        $base     = $this->slugify($name);
        $slug     = $base;
        $products = new ProductRepository();
        $counter  = 2;

        while ($products->slugExists($slug, $ignoreId)) {
            $slug = $base . '-' . $counter;
            $counter++;
            if ($counter > 50) {
                $slug = $base . '-' . substr(bin2hex(random_bytes(2)), 0, 4);
                break;
            }
        }

        return $slug;
    }

    private function slugify(string $value): string
    {
        $slug = strtolower(trim($value));
        $slug = (string) preg_replace('/[^a-z0-9]+/', '-', $slug);
        $slug = trim($slug, '-');

        return $slug === '' ? 'item-' . substr(bin2hex(random_bytes(2)), 0, 4) : substr($slug, 0, 150);
    }
}
