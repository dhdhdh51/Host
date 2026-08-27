<?php

declare(strict_types=1);

namespace Modules\Payments\Cashfree;

use App\Core\Logger;
use App\Repositories\InvoiceRepository;
use App\Services\SettingService;
use Modules\Payments\AbstractGateway;
use Modules\Payments\GatewayVerification;
use Modules\Payments\PaymentIntent;

/**
 * Cashfree Payment Gateway (Orders API).
 *
 * Flow
 * ----
 *  1. `POST /pg/orders` with headers x-client-id, x-client-secret and
 *     x-api-version returns a `payment_session_id`, which the Cashfree JS SDK
 *     uses to open checkout.
 *  2. On return we call `GET /pg/orders/{order_id}/payments` server-side and
 *     trust only that response.
 *  3. Webhooks carry `x-webhook-signature` and `x-webhook-timestamp`; the
 *     signature is base64(HMAC-SHA256(timestamp + rawBody, secret)), computed
 *     over the raw body exactly as received.
 *
 * Endpoints:
 *   sandbox https://sandbox.cashfree.com/pg
 *   live    https://api.cashfree.com/pg
 */
final class CashfreeGateway extends AbstractGateway
{
    private const API_VERSION = '2023-08-01';
    private const SDK_URL     = 'https://sdk.cashfree.com/js/v3/cashfree.js';

    public function key(): string
    {
        return 'cashfree';
    }

    public function label(): string
    {
        return 'Card / UPI / Netbanking (Cashfree)';
    }

    public function isConfigured(): bool
    {
        return $this->appId() !== '' && $this->secretKey() !== '';
    }

    private function appId(): string
    {
        return trim((string) $this->setting('app_id', ''));
    }

    private function secretKey(): string
    {
        return trim((string) $this->setting('secret_key', ''));
    }

    private function webhookSecret(): string
    {
        $secret = trim((string) $this->setting('webhook_secret', ''));

        // Cashfree signs webhooks with the client secret unless a dedicated
        // webhook secret has been issued.
        return $secret !== '' ? $secret : $this->secretKey();
    }

    private function apiBase(): string
    {
        return $this->isLive() ? 'https://api.cashfree.com/pg' : 'https://sandbox.cashfree.com/pg';
    }

    /** @return list<string> */
    private function authHeaders(): array
    {
        return [
            'x-client-id: ' . $this->appId(),
            'x-client-secret: ' . $this->secretKey(),
            'x-api-version: ' . self::API_VERSION,
        ];
    }

    public function initiatePayment(array $context): PaymentIntent
    {
        if (!$this->isConfigured()) {
            return PaymentIntent::error($this->key(), 'Cashfree is not configured. Add the app id and secret key in admin settings.');
        }

        $invoice  = $context['invoice'];
        $customer = $context['customer'];
        $amount   = round((float) $invoice['balance'], 2);

        if ($amount <= 0) {
            return PaymentIntent::error($this->key(), 'This invoice has nothing left to pay.');
        }

        $orderId = substr(preg_replace('/[^A-Za-z0-9_-]/', '', $this->makeReference((int) $invoice['id'])) ?? '', 0, 45);
        $phone   = preg_replace('/[^0-9]/', '', (string) ($customer['phone'] ?? '')) ?? '';

        $response = $this->httpJson(
            'POST',
            $this->apiBase() . '/orders',
            [
                'order_id'       => $orderId,
                'order_amount'   => $amount,
                'order_currency' => strtoupper((string) $invoice['currency']),
                'customer_details' => [
                    'customer_id'    => 'cust_' . (int) $invoice['user_id'],
                    'customer_name'  => trim(((string) ($customer['first_name'] ?? '')) . ' ' . ((string) ($customer['last_name'] ?? ''))),
                    'customer_email' => (string) ($customer['email'] ?? ''),
                    'customer_phone' => $phone !== '' ? $phone : '9999999999',
                ],
                'order_meta' => [
                    'return_url' => $context['return_url'] . (str_contains($context['return_url'], '?') ? '&' : '?') . 'order_id=' . $orderId,
                    'notify_url' => $context['webhook_url'],
                ],
                'order_note' => 'Invoice ' . (string) $invoice['invoice_number'],
                'order_tags' => [
                    'invoice_id'     => (string) (int) $invoice['id'],
                    'invoice_number' => (string) $invoice['invoice_number'],
                ],
            ],
            $this->authHeaders()
        );

        $sessionId = (string) ($response['json']['payment_session_id'] ?? '');

        if ($response['error'] !== '' || $response['status'] >= 400 || $sessionId === '') {
            $message = (string) ($response['json']['message'] ?? $response['error']);
            Logger::error('Cashfree order creation failed', [
                'status'     => $response['status'],
                'message'    => $message,
                'invoice_id' => (int) $invoice['id'],
            ]);

            return PaymentIntent::error(
                $this->key(),
                'Cashfree could not start this payment' . ($message !== '' ? ': ' . $message : '.') . ' Please try another method.'
            );
        }

        $this->recordInitiate(
            (int) $invoice['id'],
            (int) $invoice['user_id'],
            $orderId,
            $orderId,
            $amount,
            strtoupper((string) $invoice['currency']),
            ['order_id' => $orderId, 'mode' => $this->isLive() ? 'live' : 'sandbox']
        );

        return PaymentIntent::checkoutJs(
            $this->key(),
            self::SDK_URL,
            [
                'mode'               => $this->isLive() ? 'production' : 'sandbox',
                'payment_session_id' => $sessionId,
                'order_id'           => $orderId,
                'return_url'         => $context['return_url'] . (str_contains($context['return_url'], '?') ? '&' : '?') . 'order_id=' . $orderId,
            ],
            $orderId
        );
    }

    public function verifyReturn(array $params): GatewayVerification
    {
        $orderId = trim((string) ($params['order_id'] ?? ''));
        if ($orderId === '') {
            return GatewayVerification::notPaid('cancelled', 'The payment was not completed. Nothing has been charged.');
        }

        return $this->fetchOrderPayments($orderId, 'return');
    }

    public function handleWebhook(string $rawBody, array $headers): GatewayVerification
    {
        $signature = $headers['x-webhook-signature'] ?? '';
        $timestamp = $headers['x-webhook-timestamp'] ?? '';

        if ($signature === '' || $timestamp === '') {
            return GatewayVerification::invalid('Cashfree webhook is missing its signature headers.');
        }

        // Signature is over timestamp + raw body, base64 encoded.
        $expected = base64_encode(hash_hmac('sha256', $timestamp . $rawBody, $this->webhookSecret(), true));
        if (!hash_equals($expected, $signature)) {
            return GatewayVerification::invalid('Cashfree webhook signature mismatch.');
        }

        // Reject very old timestamps to blunt replay attempts.
        if (is_numeric($timestamp) && abs(time() - (int) $timestamp) > 900) {
            return GatewayVerification::invalid('Cashfree webhook timestamp is outside the accepted window.');
        }

        $payload = json_decode($rawBody, true);
        if (!is_array($payload)) {
            return GatewayVerification::invalid('Cashfree webhook body was not valid JSON.');
        }

        $type = (string) ($payload['type'] ?? '');
        if (!in_array($type, ['PAYMENT_SUCCESS_WEBHOOK', 'PAYMENT_FAILED_WEBHOOK', 'PAYMENT_USER_DROPPED_WEBHOOK'], true)) {
            return GatewayVerification::ignore($type, 'Event not relevant to invoice settlement.', ['type' => $type]);
        }

        $orderId = (string) ($payload['data']['order']['order_id'] ?? '');
        if ($orderId === '') {
            return GatewayVerification::invalid('Cashfree webhook contained no order id.');
        }

        if ($type !== 'PAYMENT_SUCCESS_WEBHOOK') {
            return GatewayVerification::notPaid(
                $type === 'PAYMENT_FAILED_WEBHOOK' ? 'failed' : 'cancelled',
                'Cashfree reported that the payment did not complete.',
                $this->resolveInvoiceId($orderId, $orderId),
                (string) ($payload['data']['payment']['cf_payment_id'] ?? ''),
                $type,
                ['order_id' => $orderId, 'type' => $type]
            );
        }

        // Even with a valid signature, re-query so the amount we record is the
        // gateway's own figure rather than the webhook body's.
        return $this->fetchOrderPayments($orderId, $type);
    }

    public function supportsRefund(): bool
    {
        return $this->isConfigured();
    }

    public function refundPayment(array $payment, float $amount, string $reason = ''): GatewayVerification
    {
        $transaction = $this->payments->findTransactionByGatewayOrder($this->key(), (string) $payment['transaction_id']);
        $orderId     = (string) ($transaction['gateway_order_id'] ?? '');

        if ($orderId === '') {
            // The stored transaction id is the cf_payment_id; find its order.
            $row     = $this->db->selectOne(
                'SELECT gateway_order_id FROM payment_transactions
                 WHERE gateway = ? AND gateway_payment_id = ? ORDER BY id DESC LIMIT 1',
                [$this->key(), (string) $payment['transaction_id']]
            );
            $orderId = (string) ($row['gateway_order_id'] ?? '');
        }

        if ($orderId === '') {
            return GatewayVerification::error('The Cashfree order for this payment could not be found; refund it in the dashboard.');
        }

        $refundId = 'RF-' . (int) $payment['id'] . '-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));

        $response = $this->httpJson(
            'POST',
            $this->apiBase() . '/orders/' . rawurlencode($orderId) . '/refunds',
            [
                'refund_amount' => round($amount, 2),
                'refund_id'     => $refundId,
                'refund_note'   => substr($reason, 0, 100),
            ],
            $this->authHeaders()
        );

        if ($response['error'] !== '' || $response['status'] >= 400) {
            $message = (string) ($response['json']['message'] ?? $response['error']);

            return GatewayVerification::error('Cashfree refund failed: ' . ($message !== '' ? $message : 'unknown error'));
        }

        return GatewayVerification::paid(
            (int) $payment['invoice_id'],
            (string) ($response['json']['cf_refund_id'] ?? $refundId),
            $amount,
            (string) $payment['currency'],
            'Refund accepted by Cashfree.',
            'refund',
            ['refund_id' => $refundId, 'order_id' => $orderId]
        );
    }

    // -----------------------------------------------------------------------

    private function fetchOrderPayments(string $orderId, string $event): GatewayVerification
    {
        $response = $this->httpJson(
            'GET',
            $this->apiBase() . '/orders/' . rawurlencode($orderId) . '/payments',
            [],
            $this->authHeaders()
        );

        if ($response['error'] !== '' || $response['status'] >= 400) {
            Logger::error('Cashfree order payments fetch failed', ['order_id' => $orderId, 'status' => $response['status']]);

            return GatewayVerification::error(
                'We could not confirm this payment with Cashfree yet. If you were charged, it will be applied automatically.'
            );
        }

        $payments = $response['json'];
        if (!is_array($payments) || $payments === []) {
            return GatewayVerification::notPaid(
                'pending',
                'Cashfree has not recorded a completed payment for this order yet.',
                $this->resolveInvoiceId($orderId, $orderId),
                '',
                $event
            );
        }

        $successful = null;
        foreach ($payments as $entry) {
            if (is_array($entry) && strtoupper((string) ($entry['payment_status'] ?? '')) === 'SUCCESS') {
                $successful = $entry;
                break;
            }
        }

        $invoiceId = $this->resolveInvoiceId($orderId, $orderId);

        if ($successful === null) {
            $last   = is_array($payments[0] ?? null) ? $payments[0] : [];
            $status = strtoupper((string) ($last['payment_status'] ?? 'PENDING'));

            $this->recordObservation(
                $invoiceId,
                'verification',
                $orderId,
                (string) ($last['cf_payment_id'] ?? ''),
                0.0,
                '',
                $status,
                'Cashfree reported ' . $status,
                ['order_id' => $orderId, 'status' => $status]
            );

            return GatewayVerification::notPaid(
                $status === 'FAILED' ? 'failed' : 'pending',
                $status === 'FAILED'
                    ? 'Cashfree reported that the payment failed. Nothing has been charged.'
                    : 'Cashfree is still processing this payment. The invoice updates automatically once it completes.',
                $invoiceId,
                (string) ($last['cf_payment_id'] ?? ''),
                $event,
                ['order_id' => $orderId, 'status' => $status]
            );
        }

        $paymentId = (string) ($successful['cf_payment_id'] ?? '');
        $amount    = round((float) ($successful['payment_amount'] ?? 0), 2);
        $currency  = strtoupper((string) ($successful['payment_currency'] ?? SettingService::get('billing.currency', 'INR')));

        if ($invoiceId === 0) {
            return GatewayVerification::error(
                'This payment could not be matched to an invoice. Support has been notified with order ' . $orderId . '.'
            );
        }

        $invoice = (new InvoiceRepository())->find($invoiceId);
        if ($invoice === null) {
            return GatewayVerification::error('The invoice for this payment no longer exists.');
        }

        $sanitised = [
            'order_id'   => $orderId,
            'payment_id' => $paymentId,
            'amount'     => $amount,
            'currency'   => $currency,
            'method'     => is_array($successful['payment_group'] ?? null) ? '' : (string) ($successful['payment_group'] ?? ''),
        ];

        $amountCheck = $this->verifyAmount($invoice, $amount);
        $this->recordObservation(
            $invoiceId,
            'payment',
            $orderId,
            $paymentId,
            $amount,
            $currency,
            'SUCCESS',
            $amountCheck['ok'] ? 'Payment verified with Cashfree.' : $amountCheck['message'],
            $sanitised
        );

        return GatewayVerification::paid(
            $invoiceId,
            $paymentId,
            $amount,
            $currency,
            $amountCheck['ok'] ? 'Payment confirmed by Cashfree.' : 'Partial payment received. ' . $amountCheck['message'],
            $event,
            $sanitised
        );
    }
}
