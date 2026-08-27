<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Repositories\InvoiceRepository;

/**
 * Invoice lifecycle: numbering, creation, recalculation and status transitions.
 *
 * Money invariants maintained here:
 *   total   = subtotal - discount + tax
 *   balance = total - paid_amount   (never negative)
 *   status  is derived from paid_amount vs total, never set arbitrarily
 */
final class InvoiceService
{
    private InvoiceRepository $invoices;

    private Database $db;

    public function __construct(?InvoiceRepository $invoices = null, ?Database $db = null)
    {
        $this->invoices = $invoices ?? new InvoiceRepository();
        $this->db       = $db ?? Database::instance();
    }

    /**
     * Reserves the next sequential invoice number.
     *
     * The counter lives in `settings` and is incremented inside a row lock, so
     * two concurrent checkouts cannot mint the same number.
     */
    public function nextInvoiceNumber(): string
    {
        $prefix  = (string) SettingService::get('billing.invoice_prefix', 'INV-');
        $padding = max(0, (int) SettingService::get('billing.invoice_number_padding', 5));
        $number  = SettingService::nextSequence('billing.invoice_next_number', 1000);

        $body = $padding > 0 ? str_pad((string) $number, $padding, '0', STR_PAD_LEFT) : (string) $number;

        $candidate = $prefix . $body;

        // Defensive: if a manual edit created a clash, keep advancing.
        $guard = 0;
        while ($this->invoices->findBy('invoice_number', $candidate) !== null && $guard < 50) {
            $number    = SettingService::nextSequence('billing.invoice_next_number', 1000);
            $body      = $padding > 0 ? str_pad((string) $number, $padding, '0', STR_PAD_LEFT) : (string) $number;
            $candidate = $prefix . $body;
            $guard++;
        }

        return $candidate;
    }

    /**
     * Creates the invoice for a newly placed order.
     *
     * Must be called inside the caller's transaction (OrderService does).
     *
     * @param array<string,mixed>       $order
     * @param array<string,mixed>       $quote  PricingService::quote() result
     * @param array<int,int>            $serviceIdsByIndex maps quote item index => service id
     */
    public function createForOrder(array $order, array $quote, array $serviceIdsByIndex = []): int
    {
        $dueDays  = max(0, (int) SettingService::get('billing.invoice_due_days', 7));
        $issueDay = gmdate('Y-m-d');
        $dueDate  = gmdate('Y-m-d', strtotime($issueDay . ' +' . $dueDays . ' days') ?: time());

        $invoiceId = $this->db->insert('invoices', [
            'invoice_number' => $this->nextInvoiceNumber(),
            'user_id'        => (int) $order['user_id'],
            'order_id'       => (int) $order['id'],
            'status'         => 'unpaid',
            'currency'       => (string) $quote['currency'],
            'subtotal'       => $this->money((float) $quote['subtotal'] + (float) $quote['setup_fees']),
            'discount'       => $this->money((float) $quote['discount']),
            'tax'            => $this->money((float) $quote['tax']),
            'total'          => $this->money((float) $quote['total']),
            'paid_amount'    => '0.00',
            'balance'        => $this->money((float) $quote['total']),
            'issue_date'     => $issueDay,
            'due_date'       => $dueDate,
            'is_renewal'     => 0,
            'notes'          => (string) SettingService::get('billing.invoice_notes', ''),
        ]);

        foreach ($quote['items'] as $index => $item) {
            $serviceId = $serviceIdsByIndex[$index] ?? null;

            $this->db->insert('invoice_items', [
                'invoice_id'  => $invoiceId,
                'service_id'  => $serviceId,
                'type'        => 'hosting',
                'description' => $this->describeItem($item),
                'quantity'    => 1,
                'unit_amount' => $this->money((float) $item['unit_price']),
                'discount'    => $this->money((float) $item['discount']),
                'tax_amount'  => $this->money((float) $item['tax']),
                'total'       => $this->money((float) $item['line_total']),
            ]);

            if ((float) $item['setup_fee'] > 0) {
                $this->db->insert('invoice_items', [
                    'invoice_id'  => $invoiceId,
                    'service_id'  => $serviceId,
                    'type'        => 'setup',
                    'description' => 'One-time setup fee - ' . (string) $item['name'],
                    'quantity'    => 1,
                    'unit_amount' => $this->money((float) $item['setup_fee']),
                    'discount'    => '0.00',
                    'tax_amount'  => '0.00',
                    'total'       => $this->money((float) $item['setup_fee']),
                ]);
            }
        }

        return $invoiceId;
    }

    /**
     * Creates a renewal invoice for one service.
     *
     * `period_start` is set to the service's current next_due_date, which is the
     * value the billing cron uses to detect "already invoiced this period" -
     * making repeated cron runs idempotent.
     *
     * @param array<string,mixed> $service
     * @param array{amount:float,tax:float,tax_label:string,total:float} $quote
     */
    public function createRenewal(array $service, array $quote): int
    {
        $dueDate    = (string) $service['next_due_date'];
        $periodEnd  = PricingService::advanceDueDate($dueDate, (string) $service['billing_cycle']);
        $currency   = (string) ($service['currency'] ?? SettingService::get('billing.currency', 'INR'));

        return $this->db->transaction(function () use ($service, $quote, $dueDate, $periodEnd, $currency): int {
            $invoiceId = $this->db->insert('invoices', [
                'invoice_number' => $this->nextInvoiceNumber(),
                'user_id'        => (int) $service['user_id'],
                'order_id'       => null,
                'status'         => 'unpaid',
                'currency'       => $currency,
                'subtotal'       => $this->money($quote['amount']),
                'discount'       => '0.00',
                'tax'            => $this->money($quote['tax']),
                'total'          => $this->money($quote['total']),
                'paid_amount'    => '0.00',
                'balance'        => $this->money($quote['total']),
                'issue_date'     => gmdate('Y-m-d'),
                'due_date'       => $dueDate,
                'is_renewal'     => 1,
                'notes'          => (string) SettingService::get('billing.invoice_notes', ''),
            ]);

            $this->db->insert('invoice_items', [
                'invoice_id'   => $invoiceId,
                'service_id'   => (int) $service['id'],
                'type'         => 'hosting',
                'description'  => sprintf(
                    '%s renewal - %s (%s)',
                    (string) ($service['product_name'] ?? 'Hosting'),
                    (string) $service['domain'],
                    cycle_label((string) $service['billing_cycle'])
                ),
                'quantity'     => 1,
                'unit_amount'  => $this->money($quote['amount']),
                'discount'     => '0.00',
                'tax_amount'   => $this->money($quote['tax']),
                'total'        => $this->money($quote['total']),
                'period_start' => $dueDate,
                'period_end'   => $periodEnd,
            ]);

            return $invoiceId;
        });
    }

    /**
     * Creates an ad-hoc invoice from the admin panel.
     *
     * @param list<array{description:string,amount:float,type?:string,service_id?:int|null}> $items
     */
    public function createManual(int $userId, array $items, string $dueDate, string $notes = ''): int
    {
        $currency = (string) SettingService::get('billing.currency', 'INR');
        $customer = $this->db->selectOne(
            'SELECT p.country, p.state FROM customer_profiles p WHERE p.user_id = ? LIMIT 1',
            [$userId]
        );
        $taxService = new TaxService();

        return $this->db->transaction(function () use ($userId, $items, $dueDate, $notes, $currency, $customer, $taxService): int {
            $subtotal = 0.0;
            $taxTotal = 0.0;
            $prepared = [];

            foreach ($items as $item) {
                $amount = round((float) $item['amount'], 2);
                $tax    = $taxService->calculate($amount, $customer);
                $subtotal += $amount;
                $taxTotal += $tax['amount'];

                $prepared[] = [
                    'description' => (string) $item['description'],
                    'amount'      => $amount,
                    'tax'         => $tax['amount'],
                    'type'        => $item['type'] ?? 'adjustment',
                    'service_id'  => $item['service_id'] ?? null,
                ];
            }

            $total = round($subtotal + $taxTotal, 2);

            $invoiceId = $this->db->insert('invoices', [
                'invoice_number' => $this->nextInvoiceNumber(),
                'user_id'        => $userId,
                'status'         => 'unpaid',
                'currency'       => $currency,
                'subtotal'       => $this->money($subtotal),
                'discount'       => '0.00',
                'tax'            => $this->money($taxTotal),
                'total'          => $this->money($total),
                'paid_amount'    => '0.00',
                'balance'        => $this->money($total),
                'issue_date'     => gmdate('Y-m-d'),
                'due_date'       => $dueDate,
                'notes'          => $notes !== '' ? $notes : (string) SettingService::get('billing.invoice_notes', ''),
            ]);

            foreach ($prepared as $item) {
                $this->db->insert('invoice_items', [
                    'invoice_id'  => $invoiceId,
                    'service_id'  => $item['service_id'],
                    'type'        => $item['type'],
                    'description' => $item['description'],
                    'quantity'    => 1,
                    'unit_amount' => $this->money($item['amount']),
                    'tax_amount'  => $this->money($item['tax']),
                    'total'       => $this->money($item['amount'] + $item['tax']),
                ]);
            }

            return $invoiceId;
        });
    }

    /**
     * Recomputes paid_amount, balance and status from the recorded payments.
     *
     * This is the only place invoice status is decided, so a duplicate webhook
     * or a manual payment cannot leave the invoice inconsistent.
     *
     * @return array{status:string,paid:float,balance:float}
     */
    public function recalculate(int $invoiceId): array
    {
        $invoice = $this->invoices->find($invoiceId);
        if ($invoice === null) {
            return ['status' => 'unknown', 'paid' => 0.0, 'balance' => 0.0];
        }

        $paid = (float) $this->db->scalar(
            'SELECT COALESCE(SUM(amount - refunded_amount), 0) FROM payments
             WHERE invoice_id = ? AND status IN ("completed","partially_refunded")',
            [$invoiceId]
        );
        $refunded = (float) $this->db->scalar(
            'SELECT COALESCE(SUM(refunded_amount), 0) FROM payments WHERE invoice_id = ?',
            [$invoiceId]
        );

        $total   = (float) $invoice['total'];
        $paid    = round($paid, 2);
        $balance = round(max(0.0, $total - $paid), 2);

        $currentStatus = (string) $invoice['status'];
        if (in_array($currentStatus, ['cancelled', 'draft'], true)) {
            $status = $currentStatus;
        } elseif ($refunded > 0 && $paid <= 0.009) {
            $status = 'refunded';
        } elseif ($balance <= 0.009 && $total > 0) {
            $status = 'paid';
        } elseif ($paid > 0.009) {
            $status = 'partially_paid';
        } elseif (strtotime((string) $invoice['due_date']) < strtotime(gmdate('Y-m-d'))) {
            $status = 'overdue';
        } else {
            $status = 'unpaid';
        }

        $update = [
            'paid_amount'     => $this->money($paid),
            'balance'         => $this->money($balance),
            'status'          => $status,
            'refunded_amount' => $this->money($refunded),
        ];

        if ($status === 'paid' && empty($invoice['paid_at'])) {
            $update['paid_at'] = gmdate('Y-m-d H:i:s');
        }
        if ($status !== 'paid') {
            $update['paid_at'] = null;
        }

        $this->db->update('invoices', $update, 'id = :iid', ['iid' => $invoiceId]);

        return ['status' => $status, 'paid' => $paid, 'balance' => $balance];
    }

    public function cancel(int $invoiceId, string $reason = ''): bool
    {
        $invoice = $this->invoices->find($invoiceId);
        if ($invoice === null) {
            return false;
        }
        if ((float) $invoice['paid_amount'] > 0) {
            return false;
        }

        $this->db->update(
            'invoices',
            [
                'status'       => 'cancelled',
                'cancelled_at' => gmdate('Y-m-d H:i:s'),
                'admin_notes'  => trim(((string) ($invoice['admin_notes'] ?? '')) . "\nCancelled: " . $reason),
                'balance'      => '0.00',
            ],
            'id = :iid',
            ['iid' => $invoiceId]
        );

        return true;
    }

    /**
     * Reopens a cancelled invoice.
     */
    public function reopen(int $invoiceId): bool
    {
        $invoice = $this->invoices->find($invoiceId);
        if ($invoice === null || (string) $invoice['status'] !== 'cancelled') {
            return false;
        }

        $this->db->update(
            'invoices',
            ['status' => 'unpaid', 'cancelled_at' => null, 'balance' => $this->money((float) $invoice['total'])],
            'id = :iid',
            ['iid' => $invoiceId]
        );
        $this->recalculate($invoiceId);

        return true;
    }

    /**
     * Sends the "invoice generated" email plus dashboard notification.
     *
     * @param array<string,mixed> $invoice
     */
    public function notifyCreated(array $invoice, ?MailService $mailer = null): void
    {
        $mailer = $mailer ?? new MailService();
        $items  = $this->invoices->items((int) $invoice['id']);

        try {
            $mailer->sendToCustomer('invoice_generated', (int) $invoice['user_id'], [
                'invoice_number'    => (string) $invoice['invoice_number'],
                'amount'            => money((float) $invoice['total'], (string) $invoice['currency']),
                'due_date'          => format_date((string) $invoice['due_date']),
                'invoice_url'       => url('/client/invoices/' . (int) $invoice['id']),
                'items_table_table' => MailService::itemsTable($items, (string) $invoice['currency']),
            ], 4);
        } catch (\Throwable $e) {
            Logger::error('Invoice email failed', ['error' => $e->getMessage(), 'invoice_id' => (int) $invoice['id']]);
        }

        NotificationService::push(
            (int) $invoice['user_id'],
            NotificationService::INVOICE_CREATED,
            'Invoice ' . (string) $invoice['invoice_number'] . ' is ready',
            money((float) $invoice['total'], (string) $invoice['currency']) . ' due by ' . format_date((string) $invoice['due_date']),
            '/client/invoices/' . (int) $invoice['id']
        );
    }

    /**
     * @param array<string,mixed> $item quote item
     */
    private function describeItem(array $item): string
    {
        $description = (string) $item['name'] . ' (' . cycle_label((string) $item['cycle']) . ')';
        if (($item['domain'] ?? '') !== '') {
            $description .= ' - ' . (string) $item['domain'];
        }

        return substr($description, 0, 255);
    }

    private function money(float $amount): string
    {
        return number_format(round($amount, 2), 2, '.', '');
    }
}
