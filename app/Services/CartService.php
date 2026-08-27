<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Session;
use App\Core\Validator;
use App\Repositories\ProductRepository;
use App\Repositories\ServiceRepository;

/**
 * Session backed shopping cart.
 *
 * The session only ever stores identifiers (product id, cycle, domain). Prices
 * are quoted through PricingService on every read, so a tampered session cannot
 * change what the customer is charged - at worst it changes which product is
 * being bought, and that product's real price is then applied.
 */
final class CartService
{
    private const KEY        = '_cart';
    private const COUPON_KEY = '_cart_coupon';
    private const MAX_ITEMS  = 10;

    private ProductRepository $products;

    private ServiceRepository $services;

    private PricingService $pricing;

    public function __construct(
        ?ProductRepository $products = null,
        ?ServiceRepository $services = null,
        ?PricingService $pricing = null
    ) {
        $this->products = $products ?? new ProductRepository();
        $this->services = $services ?? new ServiceRepository();
        $this->pricing  = $pricing ?? new PricingService();
    }

    /**
     * @return array{success:bool,message:string}
     */
    public function add(int $productId, string $cycle, string $domain): array
    {
        $product = $this->products->find($productId);
        if ($product === null || (string) $product['status'] !== 'active') {
            return ['success' => false, 'message' => 'That hosting plan is not available.'];
        }

        if (!array_key_exists($cycle, billing_cycles())) {
            return ['success' => false, 'message' => 'Choose a valid billing cycle.'];
        }
        if ($this->products->priceFor($productId, $cycle) === null) {
            return ['success' => false, 'message' => 'That billing cycle is not available for this plan.'];
        }

        $domain = strtolower(trim($domain));
        if ((int) $product['requires_domain'] === 1) {
            if ($domain === '') {
                return ['success' => false, 'message' => 'Enter the domain name you want to host.'];
            }
            $domain = preg_replace('#^https?://#', '', $domain) ?? $domain;
            $domain = rtrim(explode('/', $domain)[0], '.');
            if (str_starts_with($domain, 'www.')) {
                $domain = substr($domain, 4);
            }
            if (!Validator::isDomain($domain)) {
                return ['success' => false, 'message' => 'Enter a valid domain name, for example example.com.'];
            }
            if ($this->services->domainInUse($domain)) {
                return ['success' => false, 'message' => 'That domain is already hosted with us. Contact support if it belongs to you.'];
            }
        }

        $items = $this->items();
        if (count($items) >= self::MAX_ITEMS) {
            return ['success' => false, 'message' => 'Your cart is full. Check out before adding more plans.'];
        }

        foreach ($items as $item) {
            if ($domain !== '' && $item['domain'] === $domain) {
                return ['success' => false, 'message' => 'That domain is already in your cart.'];
            }
        }

        $items[] = [
            'product_id' => $productId,
            'cycle'      => $cycle,
            'domain'     => $domain,
            'added_at'   => time(),
        ];
        Session::put(self::KEY, $items);

        return ['success' => true, 'message' => (string) $product['name'] . ' added to your cart.'];
    }

    public function remove(int $index): void
    {
        $items = $this->items();
        if (isset($items[$index])) {
            unset($items[$index]);
            Session::put(self::KEY, array_values($items));
        }
        if ($this->items() === []) {
            $this->clearCoupon();
        }
    }

    public function updateCycle(int $index, string $cycle): bool
    {
        $items = $this->items();
        if (!isset($items[$index]) || !array_key_exists($cycle, billing_cycles())) {
            return false;
        }
        if ($this->products->priceFor((int) $items[$index]['product_id'], $cycle) === null) {
            return false;
        }
        $items[$index]['cycle'] = $cycle;
        Session::put(self::KEY, $items);

        return true;
    }

    public function clear(): void
    {
        Session::forget(self::KEY);
        $this->clearCoupon();
    }

    /**
     * @return list<array{product_id:int,cycle:string,domain:string,added_at:int}>
     */
    public function items(): array
    {
        $items = Session::get(self::KEY, []);
        if (!is_array($items)) {
            return [];
        }

        $clean = [];
        foreach ($items as $item) {
            if (!is_array($item) || !isset($item['product_id'], $item['cycle'])) {
                continue;
            }
            $clean[] = [
                'product_id' => (int) $item['product_id'],
                'cycle'      => (string) $item['cycle'],
                'domain'     => strtolower((string) ($item['domain'] ?? '')),
                'added_at'   => (int) ($item['added_at'] ?? time()),
            ];
        }

        return $clean;
    }

    public function count(): int
    {
        return count($this->items());
    }

    public function isEmpty(): bool
    {
        return $this->items() === [];
    }

    public function setCoupon(string $code): void
    {
        Session::put(self::COUPON_KEY, strtoupper(trim($code)));
    }

    public function clearCoupon(): void
    {
        Session::forget(self::COUPON_KEY);
    }

    public function couponCode(): string
    {
        $code = Session::get(self::COUPON_KEY, '');

        return is_string($code) ? $code : '';
    }

    /**
     * Fully priced cart, safe to render.
     *
     * @param array<string,mixed>|null $customer
     * @return array<string,mixed> see PricingService::quote()
     */
    public function quote(?array $customer = null): array
    {
        $quote = $this->pricing->quote(
            array_map(
                static fn (array $item): array => [
                    'product_id' => $item['product_id'],
                    'cycle'      => $item['cycle'],
                    'domain'     => $item['domain'],
                ],
                $this->items()
            ),
            $customer,
            $this->couponCode(),
            (int) (Auth::id() ?? 0)
        );

        // A coupon that has become invalid is dropped rather than silently
        // ignored, so the customer sees why the discount disappeared.
        if ($this->couponCode() !== '' && $quote['coupon'] === null) {
            $this->clearCoupon();
        }

        return $quote;
    }
}
