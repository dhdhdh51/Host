<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\TaxRepository;

/**
 * Server side tax calculation.
 *
 * Rules are matched against the customer's billing country/state (falling back
 * to the configured default country when the customer has no address yet), then
 * applied in priority order. Compound rules stack on top of the running total;
 * inclusive rules extract tax that is already inside the price.
 */
final class TaxService
{
    private TaxRepository $taxes;

    public function __construct(?TaxRepository $taxes = null)
    {
        $this->taxes = $taxes ?? new TaxRepository();
    }

    /**
     * @param array<string,mixed>|null $customer row with country/state, or null
     * @return array{amount:float,rate:float,inclusive:bool,breakdown:list<array{name:string,rate:float,amount:float}>}
     */
    public function calculate(float $taxableAmount, ?array $customer = null, bool $productTaxable = true): array
    {
        $empty = ['amount' => 0.0, 'rate' => 0.0, 'inclusive' => false, 'breakdown' => []];

        if (!$productTaxable || $taxableAmount <= 0) {
            return $empty;
        }
        if (!(bool) SettingService::get('tax.enabled', true)) {
            return $empty;
        }

        $country = strtoupper(trim((string) ($customer['country'] ?? '')));
        if ($country === '') {
            $country = strtoupper((string) SettingService::get('tax.default_country', ''));
        }
        $state = trim((string) ($customer['state'] ?? ''));

        $rules = $this->taxes->applicable($country !== '' ? $country : null, $state !== '' ? $state : null);
        if ($rules === []) {
            return $empty;
        }

        $breakdown = [];
        $total     = 0.0;
        $rateSum   = 0.0;
        $running   = $taxableAmount;
        $inclusive = false;

        foreach ($rules as $rule) {
            $rate = (float) $rule['rate'];
            if ($rate <= 0) {
                continue;
            }

            $base = ((int) $rule['compound'] === 1) ? $running : $taxableAmount;

            if ((int) $rule['inclusive'] === 1) {
                // The displayed price already contains this tax: extract it.
                $inclusive = true;
                $amount    = round($base - ($base / (1 + ($rate / 100))), 2);
            } else {
                $amount = round($base * ($rate / 100), 2);
                $running += $amount;
            }

            $breakdown[] = [
                'name'   => (string) $rule['name'],
                'rate'   => $rate,
                'amount' => $amount,
            ];
            $total   += $amount;
            $rateSum += $rate;
        }

        return [
            'amount'    => round($total, 2),
            'rate'      => round($rateSum, 3),
            'inclusive' => $inclusive,
            'breakdown' => $breakdown,
        ];
    }

    /**
     * Human summary for invoices, e.g. "GST 18%".
     *
     * @param list<array{name:string,rate:float,amount:float}> $breakdown
     */
    public function label(array $breakdown): string
    {
        if ($breakdown === []) {
            return 'Tax';
        }
        $parts = [];
        foreach ($breakdown as $entry) {
            $parts[] = sprintf('%s %s%%', $entry['name'], rtrim(rtrim(number_format($entry['rate'], 3, '.', ''), '0'), '.'));
        }

        return implode(' + ', $parts);
    }
}
