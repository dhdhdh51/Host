<?php

declare(strict_types=1);

namespace App\Controllers\PublicSite;

use App\Core\Controller;
use App\Core\Response;
use App\Repositories\ProductRepository;
use App\Services\SettingService;

final class PlanController extends Controller
{
    public function index(): Response
    {
        $products   = new ProductRepository();
        $categories = $products->categories();

        $categoryId = 0;
        $slug       = trim((string) $this->request->query('category', ''));
        if ($slug !== '') {
            foreach ($categories as $category) {
                if ((string) $category['slug'] === $slug) {
                    $categoryId = (int) $category['id'];
                    break;
                }
            }
        }

        $plans = $products->activeWithPricing($categoryId > 0 ? $categoryId : null);

        // Grouped by category for the section headings.
        $grouped = [];
        foreach ($plans as $plan) {
            $key             = (string) ($plan['category_name'] ?? 'Hosting');
            $grouped[$key][] = $plan;
        }

        return $this->view('public/plans', [
            'layout'          => 'public',
            'metaTitle'       => 'Hosting plans',
            'metaDescription' => (string) SettingService::get('branding.meta_description', ''),
            'categories'      => $categories,
            'activeCategory'  => $slug,
            'grouped'         => $grouped,
            'planCount'       => count($plans),
        ]);
    }

    public function show(): Response
    {
        $slug    = (string) $this->request->routeParam('slug', '');
        $product = (new ProductRepository())->findBySlug($slug);

        if ($product === null) {
            $this->notFound('That hosting plan is no longer available.');
        }

        return $this->view('public/plan', [
            'layout'          => 'public',
            'metaTitle'       => (string) $product['name'],
            'metaDescription' => (string) ($product['short_description'] ?? ''),
            'product'         => $product,
        ]);
    }
}
