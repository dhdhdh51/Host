<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\CouponRepository;

/**
 * Coupon validation and discount calculation.
 *
 * Every rule is enforced here and again at order creation time, because the
 * cart is stored in the session and a coupon can expire or run out between
 * applying it and checking out.
 */
final class CouponService
{
    private CouponRepository $coupons;

    public function __construct(?CouponRepository $coupons = null)
    {
        $this->coupons = $coupons ?? new CouponRepository();
    }

    /**
     * Validates a coupon against the current basket.
     *
     * @param list<array{product_id:int,cycle:string,amount:float}> $lines
     * @return array{valid:bool,message:string,coupon:array<string,mixed>|null,discount:float}
     */
    public function evaluate(string $code, int $userId, array $lines): array
    {
        $code = strtoupper(trim($code));
        if ($code === '') {
            return $this->reject('Enter a coupon code.');
        }

        $coupon = $this->coupons->findByCode($code);
        if ($coupon === null) {
            // Deliberately vague: do not confirm which codes exist.
            return $this->reject('That coupon code is not valid.');
        }
        if ((string) $coupon['status'] !== 'active') {
            return $this->reject('That coupon is no longer active.');
        }

        $now = time();
        if (!empty($coupon['starts_at']) && strtotime((string) $coupon['starts_at']) > $now) {
            return $this->reject('That coupon is not active yet.');
        }
        if (!empty($coupon['expires_at']) && strtotime((string) $coupon['expires_at']) < $now) {
            return $this->reject('That coupon has expired.');
        }

        $usageLimit = (int) $coupon['usage_limit'];
        if ($usageLimit > 0 && (int) $coupon['used_count'] >= $usageLimit) {
            return $this->reject('That coupon has reached its usage limit.');
        }

        $perUser = (int) $coupon['per_user_limit'];
        if ($userId > 0 && $perUser > 0 && $this->coupons->usageByUser((int) $coupon['id'], $userId) >= $perUser) {
            return $this->reject('You have already used that coupon.');
        }

        if ((int) $coupon['first_order_only'] === 1 && $userId > 0 && $this->coupons->userHasOrders($userId)) {
            return $this->reject('That coupon is only valid on a first order.');
        }

        // Cycle restriction ------------------------------------------------
        $allowedCycles = array_filter(array_map('trim', explode(',', (string) ($coupon['applies_to_cycles'] ?? ''))));
        $eligible      = [];
        foreach ($lines as $line) {
            if ($allowedCycles !== [] && !in_array($line['cycle'], $allowedCycles, true)) {
                continue;
            }
            $eligible[] = $line;
        }
        if ($eligible === []) {
            return $this->reject('That coupon does not apply to the billing cycle in your cart.');
        }

        // Product restriction ----------------------------------------------
        if ((string) $coupon['applies_to'] === 'selected') {
            $productIds = $this->coupons->productIds((int) $coupon['id']);
            $eligible   = array_values(array_filter(
                $eligible,
                static fn (array $line): bool => in_array($line['product_id'], $productIds, true)
            ));
            if ($eligible === []) {
                return $this->reject('That coupon does not apply to the products in your cart.');
            }
        }

        $eligibleTotal = 0.0;
        foreach ($eligible as $line) {
            $eligibleTotal += $line['amount'];
        }

        $minOrder = (float) $coupon['min_order_amount'];
        $cartTotal = 0.0;
        foreach ($lines as $line) {
            $cartTotal += $line['amount'];
        }
        if ($minOrder > 0 && $cartTotal < $minOrder) {
            return $this->reject('This coupon requires a minimum order of ' . money($minOrder) . '.');
        }

        $discount = $this->discountFor($coupon, $eligibleTotal);
        if ($discount <= 0) {
            return $this->reject('That coupon does not reduce the total of this order.');
        }

        return [
            'valid'    => true,
            'message'  => 'Coupon ' . (string) $coupon['code'] . ' applied.',
            'coupon'   => $coupon,
            'discount' => $discount,
        ];
    }

    /**
     * @param array<string,mixed> $coupon
     */
    public function discountFor(array $coupon, float $eligibleTotal): float
    {
        if ($eligibleTotal <= 0) {
            return 0.0;
        }

        if ((string) $coupon['discount_type'] === 'percentage') {
            $discount = $eligibleTotal * ((float) $coupon['discount_value'] / 100);
            $cap      = $coupon['max_discount'] === null ? 0.0 : (float) $coupon['max_discount'];
            if ($cap > 0) {
                $discount = min($discount, $cap);
            }
        } else {
            $discount = (float) $coupon['discount_value'];
        }

        // A discount never exceeds what is being discounted.
        return round(min($discount, $eligibleTotal), 2);
    }

    public function recordRedemption(int $couponId, int $userId, int $orderId, float $discount): void
    {
        $this->coupons->recordUsage($couponId, $userId, $orderId, $discount);
    }

    /**
     * @return array{valid:false,message:string,coupon:null,discount:float}
     */
    private function reject(string $message): array
    {
        return ['valid' => false, 'message' => $message, 'coupon' => null, 'discount' => 0.0];
    }
}
