<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\ProductRepository;

/**
 * The single source of truth for what an order costs.
 *
 * Nothing that arrives from the browser influences the amounts: the caller
 * supplies product ids, billing cycles and domains, and every price, setup fee,
 * discount and tax figure is looked up or computed here. The cart page, the
 * checkout POST, renewal invoicing and the admin order screen all quote through
 * this class, so they cannot disagree.
 */
final class PricingService
{
    private ProductRepository $products;

    private TaxService $tax;

    private CouponService $coupons;

    public function __construct(
        ?ProductRepository $products = null,
        ?TaxService $tax = null,
        ?CouponService $coupons = null
    ) {
        $this->products = $products ?? new ProductRepository();
        $this->tax      = $tax ?? new TaxService();
        $this->coupons  = $coupons ?? new CouponService();
    }

    /**
     * Prices a basket.
     *
     * @param list<array{product_id:int,cycle:string,domain?:string}> $lines
     * @param array<string,mixed>|null                                $customer billing address for tax
     * @return array{
     *     items: list<array<string,mixed>>,
     *     subtotal: float,
     *     setup_fees: float,
     *     discount: float,
     *     tax: float,
     *     tax_label: string,
     *     tax_breakdown: list<array{name:string,rate:float,amount:float}>,
     *     total: float,
     *     currency: string,
     *     coupon: array<string,mixed>|null,
     *     coupon_message: string,
     *     errors: list<string>
     * }
     */
    public function quote(array $lines, ?array $customer = null, string $couponCode = '', int $userId = 0): array
    {
        $currency = (string) SettingService::get('billing.currency', 'INR');
        $items    = [];
        $errors   = [];

        $subtotal  = 0.0;
        $setupFees = 0.0;

        foreach ($lines as $line) {
            $productId = (int) ($line['product_id'] ?? 0);
            $cycle     = (string) ($line['cycle'] ?? '');
            $domain    = strtolower(trim((string) ($line['domain'] ?? '')));

            $product = $this->products->find($productId);
            if ($product === null || (string) $product['status'] !== 'active') {
                $errors[] = 'One of the plans in your cart is no longer available and was removed.';
                continue;
            }

            $price = $this->products->priceFor($productId, $cycle);
            if ($price === null) {
                $errors[] = sprintf('%s is not available on a %s cycle.', (string) $product['name'], cycle_label($cycle));
                continue;
            }

            if (!$this->products->hasStock($product)) {
                $errors[] = sprintf('%s is currently out of stock.', (string) $product['name']);
                continue;
            }

            // A product level setup fee acts as the fallback for cycles that do
            // not define their own.
            $setupFee = $price['setup_fee'] > 0 ? $price['setup_fee'] : (float) $product['setup_fee'];

            $items[] = [
                'product_id'   => $productId,
                'product'      => $product,
                'name'         => (string) $product['name'],
                'cycle'        => $cycle,
                'cycle_label'  => cycle_label($cycle),
                'domain'       => $domain,
                'quantity'     => 1,
                'unit_price'   => round($price['price'], 2),
                'setup_fee'    => round($setupFee, 2),
                'taxable'      => (int) $product['taxable'] === 1,
                'trial_days'   => (int) $product['trial_days'],
                'discount'     => 0.0,
                'tax'          => 0.0,
                'line_total'   => round($price['price'] + $setupFee, 2),
            ];

            $subtotal  += $price['price'];
            $setupFees += $setupFee;
        }

        $subtotal  = round($subtotal, 2);
        $setupFees = round($setupFees, 2);

        // ---- coupon --------------------------------------------------------
        $coupon        = null;
        $couponMessage = '';
        $discount      = 0.0;

        if ($couponCode !== '' && $items !== []) {
            $evaluation = $this->coupons->evaluate(
                $couponCode,
                $userId,
                array_map(
                    static fn (array $item): array => [
                        'product_id' => $item['product_id'],
                        'cycle'      => $item['cycle'],
                        'amount'     => $item['unit_price'],
                    ],
                    $items
                )
            );

            $couponMessage = $evaluation['message'];
            if ($evaluation['valid']) {
                $coupon   = $evaluation['coupon'];
                $discount = $evaluation['discount'];
            }
        }

        // Spread the discount across lines proportionally so per-item records
        // (and therefore invoice items) stay consistent with the order total.
        if ($discount > 0 && $subtotal > 0) {
            $allocated = 0.0;
            $lastIndex = count($items) - 1;
            foreach ($items as $index => $item) {
                if ($index === $lastIndex) {
                    $share = round($discount - $allocated, 2);
                } else {
                    $share = round($discount * ($item['unit_price'] / $subtotal), 2);
                    $allocated += $share;
                }
                $items[$index]['discount'] = max(0.0, $share);
            }
        }

        // ---- tax -----------------------------------------------------------
        $taxTotal     = 0.0;
        $taxBreakdown = [];
        foreach ($items as $index => $item) {
            $taxable = round($item['unit_price'] + $item['setup_fee'] - $item['discount'], 2);
            $result  = $this->tax->calculate($taxable, $customer, $item['taxable']);

            $items[$index]['tax']        = $result['amount'];
            $items[$index]['line_total'] = round($taxable + $result['amount'], 2);

            $taxTotal += $result['amount'];
            foreach ($result['breakdown'] as $entry) {
                $key = $entry['name'] . '|' . $entry['rate'];
                if (!isset($taxBreakdown[$key])) {
                    $taxBreakdown[$key] = ['name' => $entry['name'], 'rate' => $entry['rate'], 'amount' => 0.0];
                }
                $taxBreakdown[$key]['amount'] = round($taxBreakdown[$key]['amount'] + $entry['amount'], 2);
            }
        }

        $taxTotal = round($taxTotal, 2);
        $total    = round($subtotal + $setupFees - $discount + $taxTotal, 2);

        return [
            'items'          => $items,
            'subtotal'       => $subtotal,
            'setup_fees'     => $setupFees,
            'discount'       => round($discount, 2),
            'tax'            => $taxTotal,
            'tax_label'      => $this->tax->label(array_values($taxBreakdown)),
            'tax_breakdown'  => array_values($taxBreakdown),
            'total'          => max(0.0, $total),
            'currency'       => $currency,
            'coupon'         => $coupon,
            'coupon_message' => $couponMessage,
            'errors'         => $errors,
        ];
    }

    /**
     * Prices a single renewal, used by the billing cron.
     *
     * Falls back to the amount stored on the service when the product or its
     * price has since been removed, so renewals never silently become free.
     *
     * @param array<string,mixed>      $service
     * @param array<string,mixed>|null $customer
     * @return array{amount:float,tax:float,tax_label:string,total:float,source:string}
     */
    public function quoteRenewal(array $service, ?array $customer = null): array
    {
        $productId = (int) ($service['product_id'] ?? 0);
        $cycle     = (string) $service['billing_cycle'];
        $source    = 'product_pricing';

        $amount  = null;
        $taxable = true;

        if ($productId > 0) {
            $price = $this->products->priceFor($productId, $cycle);
            if ($price !== null) {
                $amount = $price['price'];
            }
            $product = $this->products->find($productId);
            if ($product !== null) {
                $taxable = (int) $product['taxable'] === 1;
            }
        }

        if ($amount === null) {
            $amount = (float) $service['amount'];
            $source = 'service_amount';
        }

        $amount = round($amount, 2);
        $tax    = $this->tax->calculate($amount, $customer, $taxable);

        return [
            'amount'    => $amount,
            'tax'       => $tax['amount'],
            'tax_label' => $this->tax->label($tax['breakdown']),
            'total'     => round($amount + $tax['amount'], 2),
            'source'    => $source,
        ];
    }

    /**
     * Advances a due date by one billing cycle.
     *
     * Uses the calendar so a monthly service on the 31st lands on the last day
     * of shorter months instead of skipping a month.
     */
    public static function advanceDueDate(string $currentDueDate, string $cycle): string
    {
        $months = cycle_months($cycle);
        if ($months <= 0) {
            return $currentDueDate;
        }

        $date = \DateTimeImmutable::createFromFormat('Y-m-d', $currentDueDate);
        if ($date === false) {
            $date = new \DateTimeImmutable('today');
        }

        $day      = (int) $date->format('j');
        $advanced = $date->modify('first day of this month')->modify('+' . $months . ' month');
        $lastDay  = (int) $advanced->format('t');

        return $advanced->setDate(
            (int) $advanced->format('Y'),
            (int) $advanced->format('n'),
            min($day, $lastDay)
        )->format('Y-m-d');
    }
}
