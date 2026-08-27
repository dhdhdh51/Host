<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Repositories\InvoiceRepository;
use App\Repositories\OrderRepository;
use App\Repositories\PaymentRepository;
use App\Repositories\ServiceRepository;

/**
 * Recording money and reacting to it.
 *
 * Two rules drive everything in this class:
 *
 *  1. **Server-side verification only.** A payment is recorded because a gateway
 *     told us so through a signed webhook or a server-to-server verification
 *     call - never because a browser landed on a success URL.
 *  2. **Idempotency.** `payments (gateway, transaction_id)` is unique in the
 *     database. Recording the same gateway transaction twice is detected and
 *     becomes a no-op, so a retried webhook cannot double-credit an invoice or
 *     provision a second hosting account.
 */
final class PaymentService
{
    public const RESULT_RECORDED  = 'recorded';
    public const RESULT_DUPLICATE = 'duplicate';
    public const RESULT_REJECTED  = 'rejected';

    private Database $db;

    private PaymentRepository $payments;

    private InvoiceRepository $invoices;

    private OrderRepository $orders;

    private ServiceRepository $services;

    private InvoiceService $invoiceService;

    private ProvisioningService $provisioning;

    private MailService $mailer;

    public function __construct(
        ?Database $db = null,
        ?PaymentRepository $payments = null,
        ?InvoiceRepository $invoices = null,
        ?OrderRepository $orders = null,
        ?ServiceRepository $services = null,
        ?InvoiceService $invoiceService = null,
        ?ProvisioningService $provisioning = null,
        ?MailService $mailer = null
    ) {
        $this->db             = $db ?? Database::instance();
        $this->payments       = $payments ?? new PaymentRepository();
        $this->invoices       = $invoices ?? new InvoiceRepository();
        $this->orders         = $orders ?? new OrderRepository();
        $this->services       = $services ?? new ServiceRepository();
        $this->invoiceService = $invoiceService ?? new InvoiceService();
        $this->provisioning   = $provisioning ?? new ProvisioningService();
        $this->mailer         = $mailer ?? new MailService();
    }

    /**
     * Records a verified payment against an invoice and triggers everything that
     * follows from it (provisioning, reactivation, receipts).
     *
     * @param array{
     *     invoice_id:int,
     *     gateway:string,
     *     transaction_id:string,
     *     amount:float,
     *     currency?:string,
     *     fee?:float,
     *     notes?:string,
     *     recorded_by?:int|null,
     *     paid_at?:string|null
     * } $input
     * @return array{status:string,message:string,payment_id:int,invoice_status:string}
     */
    public function recordPayment(array $input): array
    {
        $invoiceId     = (int) $input['invoice_id'];
        $gateway       = strtolower(trim((string) $input['gateway']));
        $transactionId = trim((string) $input['transaction_id']);
        $amount        = round((float) $input['amount'], 2);
        $currency      = strtoupper((string) ($input['currency'] ?? SettingService::get('billing.currency', 'INR')));

        if ($transactionId === '') {
            return $this->reject($invoiceId, 'The gateway did not supply a transaction reference.');
        }
        if ($amount <= 0) {
            return $this->reject($invoiceId, 'A payment amount must be greater than zero.');
        }

        // ---- idempotency: has this exact gateway transaction landed before? --
        $existing = $this->payments->findByGatewayTransaction($gateway, $transactionId);
        if ($existing !== null) {
            Logger::info('Duplicate payment ignored', [
                'gateway'    => $gateway,
                'invoice_id' => $invoiceId,
                'payment_id' => (int) $existing['id'],
            ]);

            return [
                'status'         => self::RESULT_DUPLICATE,
                'message'        => 'This payment was already recorded.',
                'payment_id'     => (int) $existing['id'],
                'invoice_status' => (string) ($this->invoices->find((int) $existing['invoice_id'])['status'] ?? 'unknown'),
            ];
        }

        $invoice = $this->invoices->find($invoiceId);
        if ($invoice === null) {
            return $this->reject($invoiceId, 'The invoice referenced by this payment does not exist.');
        }
        if ((string) $invoice['status'] === 'cancelled') {
            return $this->reject($invoiceId, 'The invoice was cancelled; the payment needs manual review.');
        }

        // ---- currency verification -------------------------------------------
        if ($currency !== strtoupper((string) $invoice['currency'])) {
            Logger::error('Payment currency mismatch', [
                'invoice_id'       => $invoiceId,
                'invoice_currency' => (string) $invoice['currency'],
                'paid_currency'    => $currency,
            ]);

            return $this->reject(
                $invoiceId,
                sprintf(
                    'Currency mismatch: invoice is in %s but the payment arrived in %s. Held for manual review.',
                    (string) $invoice['currency'],
                    $currency
                )
            );
        }

        $balanceBefore = round((float) $invoice['balance'], 2);
        $orderId       = $invoice['order_id'] === null ? 0 : (int) $invoice['order_id'];

        // ---- write everything atomically -------------------------------------
        $paymentId = $this->db->transaction(function () use (
            $invoiceId,
            $invoice,
            $gateway,
            $transactionId,
            $amount,
            $currency,
            $input
        ): int {
            $paymentId = $this->db->insert('payments', [
                'invoice_id'     => $invoiceId,
                'user_id'        => (int) $invoice['user_id'],
                'gateway'        => $gateway,
                'transaction_id' => $transactionId,
                'amount'         => number_format($amount, 2, '.', ''),
                'fee'            => number_format(round((float) ($input['fee'] ?? 0), 2), 2, '.', ''),
                'currency'       => $currency,
                'status'         => 'completed',
                'paid_at'        => $input['paid_at'] ?? gmdate('Y-m-d H:i:s'),
                'notes'          => isset($input['notes']) ? substr((string) $input['notes'], 0, 500) : null,
                'recorded_by'    => $input['recorded_by'] ?? null,
            ]);

            $this->db->update(
                'invoices',
                [
                    'payment_method' => $gateway,
                    'transaction_id' => substr($transactionId, 0, 120),
                ],
                'id = :iid',
                ['iid' => $invoiceId]
            );

            return $paymentId;
        });

        $state = $this->invoiceService->recalculate($invoiceId);

        AuditLogger::log(
            'payment.recorded',
            'payments',
            sprintf(
                'Payment of %s received for invoice %s via %s (ref %s)',
                money($amount, $currency),
                (string) $invoice['invoice_number'],
                $gateway,
                $transactionId
            ),
            'invoice',
            $invoiceId,
            $input['recorded_by'] ?? null
        );

        // ---- post-payment side effects ---------------------------------------
        // Deliberately outside the transaction: a mail or API hiccup must never
        // roll back a recorded payment.
        $this->afterPayment($invoice, $state, $amount, $gateway, $transactionId, $orderId, $balanceBefore);

        return [
            'status'         => self::RESULT_RECORDED,
            'message'        => $state['status'] === 'paid'
                ? 'Payment recorded and the invoice is now paid.'
                : 'Payment recorded. ' . money($state['balance'], $currency) . ' remains outstanding.',
            'payment_id'     => $paymentId,
            'invoice_status' => $state['status'],
        ];
    }

    /**
     * Provisioning, reactivation and receipts.
     *
     * @param array<string,mixed>                              $invoice
     * @param array{status:string,paid:float,balance:float}     $state
     */
    private function afterPayment(
        array $invoice,
        array $state,
        float $amount,
        string $gateway,
        string $transactionId,
        int $orderId,
        float $balanceBefore
    ): void {
        $invoiceId = (int) $invoice['id'];
        $userId    = (int) $invoice['user_id'];
        $currency  = (string) $invoice['currency'];

        try {
            $this->mailer->sendToCustomer('payment_confirmation', $userId, [
                'invoice_number' => (string) $invoice['invoice_number'],
                'amount'         => money($amount, $currency),
                'payment_method' => ucfirst($gateway),
                'transaction_id' => $transactionId,
                'invoice_url'    => url('/client/invoices/' . $invoiceId),
            ], 2);

            NotificationService::push(
                $userId,
                NotificationService::PAYMENT_RECEIVED,
                'Payment received',
                money($amount, $currency) . ' applied to invoice ' . (string) $invoice['invoice_number'] . '.',
                '/client/invoices/' . $invoiceId
            );
        } catch (\Throwable $e) {
            Logger::error('Payment receipt notification failed', ['error' => $e->getMessage(), 'invoice_id' => $invoiceId]);
        }

        // Only a fully settled invoice unlocks hosting.
        if ($state['status'] !== 'paid') {
            Logger::info('Invoice partially paid; provisioning not triggered', [
                'invoice_id' => $invoiceId,
                'balance'    => $state['balance'],
            ]);

            return;
        }

        // ---- new order: start provisioning ----------------------------------
        if ($orderId > 0) {
            try {
                $this->orders->markPaid($orderId, $gateway);
                $jobIds = $this->provisioning->enqueueForOrder($orderId);

                if ($jobIds !== []) {
                    NotificationService::push(
                        $userId,
                        NotificationService::PROVISIONING,
                        'Setting up your hosting',
                        'Your payment is confirmed and your hosting account is being created.',
                        '/client/services'
                    );
                }
            } catch (\Throwable $e) {
                // The payment is safe; provisioning can be retried by staff.
                Logger::critical('Provisioning could not be queued after payment', [
                    'error'      => $e->getMessage(),
                    'order_id'   => $orderId,
                    'invoice_id' => $invoiceId,
                ]);
                AuditLogger::system(
                    'provisioning.enqueue_failed',
                    'provisioning',
                    'Payment recorded but provisioning could not be queued for order #' . $orderId . '. Retry from the admin panel.',
                    'order',
                    $orderId
                );
            }
        }

        // ---- renewal of an existing service: reactivate if needed ------------
        if ($balanceBefore > 0 && (bool) SettingService::get('automation.auto_unsuspend_on_payment', true)) {
            $this->reactivateServicesFor($invoiceId);
        }

        $this->extendRenewedServices($invoiceId);
    }

    /**
     * Suspended services covered by a now-paid invoice get queued for
     * reactivation, provided nothing else is still outstanding.
     */
    private function reactivateServicesFor(int $invoiceId): void
    {
        foreach ($this->services->forInvoice($invoiceId) as $service) {
            if ((string) $service['status'] !== 'suspended') {
                continue;
            }
            if ($this->services->hasOutstandingInvoices((int) $service['id'])) {
                AuditLogger::service(
                    (int) $service['id'],
                    'unsuspend.skipped',
                    'info',
                    'Invoice paid, but another invoice is still outstanding, so the service stays suspended.'
                );
                continue;
            }

            $this->provisioning->enqueueAction('unsuspend', (int) $service['id'], 'invoice-' . $invoiceId, 2);
            AuditLogger::service((int) $service['id'], 'unsuspend.queued', 'info', 'Reactivation queued after payment.');
        }
    }

    /**
     * Moves the due date forward for services renewed by this invoice.
     *
     * `period_start` on the invoice item is compared with the service's current
     * next_due_date so paying the same renewal invoice twice (or replaying a
     * webhook) cannot advance the date twice.
     */
    private function extendRenewedServices(int $invoiceId): void
    {
        $items = $this->db->select(
            'SELECT ii.service_id, ii.period_start, ii.period_end, s.billing_cycle, s.next_due_date, s.domain
             FROM invoice_items ii
             INNER JOIN services s ON s.id = ii.service_id
             INNER JOIN invoices i ON i.id = ii.invoice_id
             WHERE ii.invoice_id = ? AND i.is_renewal = 1 AND ii.period_start IS NOT NULL',
            [$invoiceId]
        );

        foreach ($items as $item) {
            $serviceId = (int) $item['service_id'];
            $current   = (string) $item['next_due_date'];
            $period    = (string) $item['period_start'];

            if ($current !== $period) {
                // Already advanced for this period.
                continue;
            }

            $newDue = (string) ($item['period_end'] ?? PricingService::advanceDueDate($current, (string) $item['billing_cycle']));

            $this->db->update(
                'services',
                [
                    'next_due_date'     => $newDue,
                    'last_renewal_date' => gmdate('Y-m-d'),
                    'expiry_date'       => $newDue,
                ],
                'id = :sid AND next_due_date = :old',
                ['sid' => $serviceId, 'old' => $current]
            );

            AuditLogger::service(
                $serviceId,
                'renewed',
                'success',
                sprintf('Renewal paid. Next due date moved from %s to %s.', $current, $newDue)
            );
        }
    }

    /**
     * Records a manual/bank payment entered by staff.
     *
     * @return array{status:string,message:string,payment_id:int,invoice_status:string}
     */
    public function recordManualPayment(
        int $invoiceId,
        float $amount,
        string $reference,
        string $notes,
        int $staffId,
        string $method = 'manual'
    ): array {
        $reference = trim($reference);
        if ($reference === '') {
            // Staff often have no bank reference: generate a traceable one so the
            // uniqueness guarantee still holds.
            $reference = 'MANUAL-' . gmdate('YmdHis') . '-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
        }

        return $this->recordPayment([
            'invoice_id'     => $invoiceId,
            'gateway'        => $method,
            'transaction_id' => $reference,
            'amount'         => $amount,
            'notes'          => $notes,
            'recorded_by'    => $staffId,
        ]);
    }

    /**
     * Issues a refund record and applies the configured service policy.
     *
     * The gateway API call (when supported) happens in the gateway module; this
     * method owns the bookkeeping and the service consequence.
     *
     * @return array{success:bool,message:string,refund_id:int}
     */
    public function refund(
        int $paymentId,
        float $amount,
        string $reason,
        string $serviceAction,
        int $staffId,
        ?string $gatewayRefundId = null
    ): array {
        $payment = $this->payments->find($paymentId);
        if ($payment === null) {
            return ['success' => false, 'message' => 'That payment does not exist.', 'refund_id' => 0];
        }

        $amount        = round($amount, 2);
        $alreadyRefund = round((float) $payment['refunded_amount'], 2);
        $refundable    = round((float) $payment['amount'] - $alreadyRefund, 2);

        if ($amount <= 0) {
            return ['success' => false, 'message' => 'Enter a refund amount greater than zero.', 'refund_id' => 0];
        }
        if ($amount > $refundable + 0.009) {
            return [
                'success'   => false,
                'message'   => 'The maximum refundable amount for this payment is ' . money($refundable, (string) $payment['currency']) . '.',
                'refund_id' => 0,
            ];
        }
        if (!in_array($serviceAction, ['none', 'suspend', 'terminate'], true)) {
            $serviceAction = 'none';
        }

        $invoiceId = (int) $payment['invoice_id'];

        $refundId = $this->db->transaction(function () use ($payment, $paymentId, $amount, $reason, $serviceAction, $staffId, $gatewayRefundId, $invoiceId): int {
            $refundId = $this->payments->createRefund([
                'payment_id'        => $paymentId,
                'invoice_id'        => $invoiceId,
                'user_id'           => (int) $payment['user_id'],
                'amount'            => number_format($amount, 2, '.', ''),
                'currency'          => (string) $payment['currency'],
                'gateway'           => (string) $payment['gateway'],
                'gateway_refund_id' => $gatewayRefundId,
                'status'            => 'completed',
                'reason'            => substr($reason, 0, 255),
                'service_action'    => $serviceAction,
                'created_by'        => $staffId,
            ]);

            $newRefunded = round((float) $payment['refunded_amount'] + $amount, 2);
            $fullyRefund = $newRefunded >= round((float) $payment['amount'], 2) - 0.009;

            $this->db->update(
                'payments',
                [
                    'refunded_amount' => number_format($newRefunded, 2, '.', ''),
                    'status'          => $fullyRefund ? 'refunded' : 'partially_refunded',
                ],
                'id = :pid',
                ['pid' => $paymentId]
            );

            return $refundId;
        });

        $this->invoiceService->recalculate($invoiceId);

        AuditLogger::log(
            'payment.refunded',
            'payments',
            sprintf(
                'Refunded %s from payment #%d (%s). Service policy: %s. Reason: %s',
                money($amount, (string) $payment['currency']),
                $paymentId,
                (string) $payment['gateway'],
                $serviceAction,
                $reason
            ),
            'payment',
            $paymentId,
            $staffId
        );

        // Customer data is never destroyed implicitly - only when staff chose it.
        if ($serviceAction !== 'none') {
            foreach ($this->services->forInvoice($invoiceId) as $service) {
                $action = $serviceAction === 'terminate' ? 'terminate' : 'suspend';
                $this->provisioning->enqueueAction(
                    $action,
                    (int) $service['id'],
                    'refund-' . $refundId,
                    2
                );
                AuditLogger::service(
                    (int) $service['id'],
                    $action . '.queued',
                    'info',
                    'Queued after a refund was issued (' . $reason . ').'
                );
            }
        }

        return [
            'success'   => true,
            'message'   => 'Refund of ' . money($amount, (string) $payment['currency']) . ' recorded.',
            'refund_id' => $refundId,
        ];
    }

    /**
     * Marks a free (zero total) invoice as settled so provisioning can start
     * without any gateway involvement.
     *
     * @return array{status:string,message:string,payment_id:int,invoice_status:string}
     */
    public function settleFreeInvoice(int $invoiceId): array
    {
        $invoice = $this->invoices->find($invoiceId);
        if ($invoice === null) {
            return $this->reject($invoiceId, 'Invoice not found.');
        }
        if (round((float) $invoice['total'], 2) > 0.009) {
            return $this->reject($invoiceId, 'This invoice has a balance and cannot be settled for free.');
        }

        $this->db->update(
            'invoices',
            [
                'status'         => 'paid',
                'paid_amount'    => '0.00',
                'balance'        => '0.00',
                'paid_at'        => gmdate('Y-m-d H:i:s'),
                'payment_method' => 'free',
            ],
            'id = :iid',
            ['iid' => $invoiceId]
        );

        $orderId = $invoice['order_id'] === null ? 0 : (int) $invoice['order_id'];
        if ($orderId > 0) {
            $this->orders->markPaid($orderId, 'free');
            $this->provisioning->enqueueForOrder($orderId);
        }

        AuditLogger::log(
            'invoice.settled_free',
            'invoices',
            'Zero-total invoice ' . (string) $invoice['invoice_number'] . ' settled without payment.',
            'invoice',
            $invoiceId
        );

        return [
            'status'         => self::RESULT_RECORDED,
            'message'        => 'No payment was required. Your hosting is being set up.',
            'payment_id'     => 0,
            'invoice_status' => 'paid',
        ];
    }

    /**
     * @return array{status:string,message:string,payment_id:int,invoice_status:string}
     */
    private function reject(int $invoiceId, string $message): array
    {
        Logger::warning('Payment rejected', ['invoice_id' => $invoiceId, 'reason' => $message]);
        AuditLogger::system('payment.rejected', 'payments', $message, 'invoice', $invoiceId);

        return [
            'status'         => self::RESULT_REJECTED,
            'message'        => $message,
            'payment_id'     => 0,
            'invoice_status' => 'unknown',
        ];
    }
}
