<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Request;
use App\Repositories\InvoiceRepository;
use App\Repositories\UserRepository;
use Modules\Payments\GatewayInterface;
use Modules\Payments\GatewayManager;
use Modules\Payments\GatewayVerification;
use Modules\Payments\PaymentIntent;

/**
 * Glue between invoices and the payment gateway modules.
 *
 * Keeps the controllers thin and, crucially, keeps the "only trust verified
 * results" rule in one place: both the browser return path and the webhook path
 * funnel through apply(), which hands the verified figures to PaymentService.
 */
final class CheckoutService
{
    private GatewayManager $gateways;

    private InvoiceRepository $invoices;

    private UserRepository $users;

    private PaymentService $payments;

    private Database $db;

    public function __construct(
        ?GatewayManager $gateways = null,
        ?InvoiceRepository $invoices = null,
        ?UserRepository $users = null,
        ?PaymentService $payments = null,
        ?Database $db = null
    ) {
        $this->gateways = $gateways ?? new GatewayManager();
        $this->invoices = $invoices ?? new InvoiceRepository();
        $this->users    = $users ?? new UserRepository();
        $this->payments = $payments ?? new PaymentService();
        $this->db       = $db ?? Database::instance();
    }

    public function gateways(): GatewayManager
    {
        return $this->gateways;
    }

    /**
     * Starts a payment attempt for an invoice.
     *
     * @param array<string,mixed> $invoice
     */
    public function begin(array $invoice, string $gatewayKey): PaymentIntent
    {
        $gateway = $this->gateways->resolve($gatewayKey);
        if ($gateway === null) {
            return PaymentIntent::error(
                $gatewayKey,
                'No payment method is available right now. Please contact support to settle this invoice.'
            );
        }

        if (round((float) $invoice['balance'], 2) <= 0) {
            return PaymentIntent::error($gateway->key(), 'This invoice is already settled.');
        }

        $customer = $this->users->find((int) $invoice['user_id']) ?? [];

        try {
            $intent = $gateway->initiatePayment([
                'invoice'     => $invoice,
                'customer'    => $customer,
                'return_url'  => url('/client/invoices/' . (int) $invoice['id'] . '/return/' . $gateway->key()),
                'cancel_url'  => url('/client/invoices/' . (int) $invoice['id']),
                'webhook_url' => url('/webhook/' . $gateway->key()),
            ]);
        } catch (\Throwable $e) {
            Logger::error('Gateway initiation threw', [
                'gateway'    => $gateway->key(),
                'invoice_id' => (int) $invoice['id'],
                'error'      => $e->getMessage(),
            ]);

            return PaymentIntent::error($gateway->key(), 'The payment provider could not be reached. Please try again shortly.');
        }

        if (!$intent->failed()) {
            AuditLogger::log(
                'payment.initiated',
                'payments',
                sprintf(
                    'Payment started for invoice %s via %s (%s)',
                    (string) $invoice['invoice_number'],
                    $gateway->key(),
                    $intent->reference
                ),
                'invoice',
                (int) $invoice['id']
            );
        }

        return $intent;
    }

    /**
     * Handles the customer returning from the gateway.
     *
     * @param array<string,mixed> $params
     * @return array{status:string,message:string,paid:bool}
     */
    public function handleReturn(string $gatewayKey, array $params, int $expectedInvoiceId = 0): array
    {
        $gateway = $this->gateways->get($gatewayKey);
        if ($gateway === null) {
            return ['status' => 'error', 'message' => 'Unknown payment method.', 'paid' => false];
        }

        try {
            $verification = $gateway->verifyReturn($params);
        } catch (\Throwable $e) {
            Logger::error('Gateway return verification threw', ['gateway' => $gatewayKey, 'error' => $e->getMessage()]);

            return [
                'status'  => 'error',
                'message' => 'We could not confirm your payment automatically. If you were charged, it will be applied shortly.',
                'paid'    => false,
            ];
        }

        return $this->apply($gateway, $verification, 'return', $expectedInvoiceId);
    }

    /**
     * Handles a webhook delivery. Always writes a webhook_logs row.
     *
     * @param array<string,string> $headers
     * @return array{http_status:int,body:string}
     */
    public function handleWebhook(string $gatewayKey, string $rawBody, array $headers): array
    {
        $gateway = $this->gateways->get($gatewayKey);
        if ($gateway === null) {
            $this->logWebhook($gatewayKey, '', false, 404, '', $rawBody, false, false, 'Unknown gateway.');

            return ['http_status' => 404, 'body' => 'unknown gateway'];
        }

        try {
            $verification = $gateway->handleWebhook($rawBody, $headers);
        } catch (\Throwable $e) {
            Logger::error('Webhook handling threw', ['gateway' => $gatewayKey, 'error' => $e->getMessage()]);
            $this->logWebhook($gatewayKey, '', false, 500, '', $rawBody, false, false, $e->getMessage());

            // 500 asks the gateway to retry.
            return ['http_status' => 500, 'body' => 'error'];
        }

        if (!$verification->signatureValid) {
            $this->logWebhook(
                $gatewayKey,
                $verification->event,
                false,
                401,
                $verification->transactionId,
                $rawBody,
                false,
                false,
                $verification->message
            );
            Logger::warning('Rejected webhook with invalid signature', [
                'gateway' => $gatewayKey,
                'ip'      => Request::clientIp(),
            ]);

            // 401 and no retry: an unsigned payload is never processed.
            return ['http_status' => 401, 'body' => 'invalid signature'];
        }

        if ($verification->ignored) {
            $this->logWebhook(
                $gatewayKey,
                $verification->event,
                true,
                200,
                $verification->transactionId,
                $rawBody,
                true,
                false,
                $verification->message
            );

            return ['http_status' => 200, 'body' => 'ignored'];
        }

        $outcome = $this->apply($gateway, $verification, 'webhook');

        $this->logWebhook(
            $gatewayKey,
            $verification->event,
            true,
            200,
            $verification->transactionId,
            $rawBody,
            true,
            $outcome['status'] === PaymentService::RESULT_DUPLICATE,
            $outcome['message']
        );

        // 200 for anything we understood, including duplicates, so the gateway
        // stops retrying. Only genuine server errors return 5xx.
        return ['http_status' => $outcome['status'] === 'error' ? 500 : 200, 'body' => 'ok'];
    }

    /**
     * Records a verified payment.
     *
     * @return array{status:string,message:string,paid:bool}
     */
    private function apply(
        GatewayInterface $gateway,
        GatewayVerification $verification,
        string $source,
        int $expectedInvoiceId = 0
    ): array {
        if (!$verification->paid) {
            return [
                'status'  => $verification->status,
                'message' => $verification->message,
                'paid'    => false,
            ];
        }

        // Guard against a return URL being replayed against a different invoice.
        if ($expectedInvoiceId > 0 && $verification->invoiceId !== $expectedInvoiceId) {
            Logger::warning('Gateway verification invoice mismatch', [
                'gateway'  => $gateway->key(),
                'expected' => $expectedInvoiceId,
                'received' => $verification->invoiceId,
            ]);

            return [
                'status'  => 'error',
                'message' => 'This payment does not belong to the invoice you were viewing. Support has been notified.',
                'paid'    => false,
            ];
        }

        $result = $this->payments->recordPayment([
            'invoice_id'     => $verification->invoiceId,
            'gateway'        => $gateway->key(),
            'transaction_id' => $verification->transactionId,
            'amount'         => $verification->amount,
            'currency'       => $verification->currency,
            'notes'          => 'Confirmed via ' . $source . '.',
        ]);

        $paid = in_array($result['status'], [PaymentService::RESULT_RECORDED, PaymentService::RESULT_DUPLICATE], true);

        return [
            'status'  => $result['status'],
            'message' => $result['status'] === PaymentService::RESULT_DUPLICATE
                ? 'This payment was already confirmed. Your invoice is up to date.'
                : $result['message'],
            'paid'    => $paid,
        ];
    }

    private function logWebhook(
        string $gateway,
        string $event,
        bool $signatureValid,
        int $httpStatus,
        string $reference,
        string $rawBody,
        bool $processed,
        bool $duplicate,
        string $message
    ): void {
        try {
            $this->db->insert('webhook_logs', [
                'gateway'         => substr($gateway, 0, 40),
                'event'           => $event !== '' ? substr($event, 0, 80) : null,
                'signature_valid' => $signatureValid ? 1 : 0,
                'http_status'     => $httpStatus,
                'ip_address'      => Request::clientIp(),
                'reference'       => $reference !== '' ? substr($reference, 0, 190) : null,
                'payload'         => $this->sanitisePayload($rawBody),
                'processed'       => $processed ? 1 : 0,
                'duplicate'       => $duplicate ? 1 : 0,
                'error'           => $message !== '' ? substr($message, 0, 500) : null,
            ]);
        } catch (\Throwable $e) {
            Logger::error('Webhook log write failed', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Webhook bodies can contain card metadata and tokens: redact and truncate
     * before persisting.
     */
    private function sanitisePayload(string $rawBody): string
    {
        $decoded = json_decode($rawBody, true);
        if (is_array($decoded)) {
            return substr(
                (string) json_encode(Logger::redact($decoded), JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR),
                0,
                8000
            );
        }

        // Form encoded (PayU): drop the hash and any key-ish fields.
        $params = [];
        parse_str($rawBody, $params);
        if ($params !== []) {
            return substr((string) json_encode(Logger::redact($params), JSON_UNESCAPED_SLASHES), 0, 8000);
        }

        return substr($rawBody, 0, 2000);
    }
}
