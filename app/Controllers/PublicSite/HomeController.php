<?php

declare(strict_types=1);

namespace App\Controllers\PublicSite;

use App\Core\Controller;
use App\Core\Response;
use App\Repositories\ProductRepository;
use App\Services\SettingService;

final class HomeController extends Controller
{
    public function index(): Response
    {
        $products = new ProductRepository();
        $plans    = $products->activeWithPricing();

        // Featured first, then the cheapest three so the landing page always
        // shows something useful even before an operator sets "featured".
        usort($plans, static function (array $a, array $b): int {
            $featured = ((int) $b['is_featured']) <=> ((int) $a['is_featured']);
            if ($featured !== 0) {
                return $featured;
            }

            return ((int) $a['sort_order']) <=> ((int) $b['sort_order']);
        });

        return $this->view('public/home', [
            'layout'          => 'public',
            'metaTitle'       => (string) SettingService::get('branding.meta_title', 'Managed hosting'),
            'metaDescription' => (string) SettingService::get('branding.meta_description', ''),
            'plans'           => array_slice($plans, 0, 3),
            'totalPlans'      => count($plans),
        ]);
    }
}
