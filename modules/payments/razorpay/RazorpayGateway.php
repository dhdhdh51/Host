<?php

declare(strict_types=1);

namespace Modules\Payments\Razorpay;

use App\Core\Logger;
use App\Repositories\InvoiceRepository;
use App\Services\SettingService;
use Modules\Payments\AbstractGateway;
use Modules\Payments\GatewayVerification;
use Modules\Payments\PaymentIntent;

/**
 * Razorpay (Standard Checkout).
 *
 * Flow
 * ----
 *  1. `POST /v1/orders` (Basic auth: key_id:key_secret) creates an order for the
 *     invoice balance in the smallest currency unit.
 *  2. The customer pays through Razorpay's checkout.js, which returns
 *     razorpay_order_id, razorpay_payment_id and razorpay_signature.
 *  3. verifyReturn() recomputes HMAC-SHA256("<order_id>|<payment_id>", key_secret)
 *     and then re-fetches the payment server-side, so a forged browser POST is
 *     rejected twice over.
 *  4. Webhooks are authenticated with HMAC-SHA256 of the *raw* body using the
 *     webhook secret, delivered in X-Razorpay-Signature.
 *
 * Reference: Razorpay Payment Gateway API (orders, payments, refunds) and the
 * webhook signature scheme documented at razorpay.com/docs/webhooks.
 */
final class RazorpayGateway extends AbstractGateway
{
    private const API_BASE   = 'https://api.razorpay.com/v1';
    private const CHECKOUT   = 'https://checkout.razorpay.com/v1/checkout.js';

    /** Currencies Razorpay quotes in a 1:1 minor unit (no x100). */
    private const ZERO_DECIMAL = ['JPY', 'KRW', 'VND'];

    public function key(): string
    {
        return 'razorpay';
    }

    public function label(): string
    {
        return 'Card / UPI / Netbanking (Razorpay)';
    }

    public function isConfigured(): bool
    {
        return $this->keyId() !== '' && $this->keySecret() !== '';
    }

    private function keyId(): string
    {
        return trim((string) $this->setting('key_id', ''));
    }

    private function keySecret(): string
    {
        return trim((string) $this->setting('key_secret', ''));
    }

    private function webhookSecret(): string
    {
        return trim((string) $this->setting('webhook_secret', ''));
    }

    public function initiatePayment(array $context): PaymentIntent
    {
        if (!$this->isConfigured()) {
            return PaymentIntent::error($this->key(), 'Razorpay is not configured. Add the key id and secret in admin settings.');
        }

        $invoice   = $context['invoice'];
        $customer  = $context['customer'];
        $reference = $this->makeReference((int) $invoice['id']);
        $currency  = strtoupper((string) $invoice['currency']);
        $amount    = round((float) $invoice['balance'], 2);

        if ($amount <= 0) {
            return PaymentIntent::error($this->key(), 'This invoice has nothing left to pay.');
        }

        $response = $this->httpJson(
            'POST',
            self::API_BASE . '/orders',
            [
                'amount'   => $this->toMinorUnit($amount, $currency),
                'currency' => $currency,
                'receipt'  => $reference,
                'notes'    => [
                    'invoice_number' => (string) $invoice['invoice_number'],
                    'invoice_id'     => (string) (int) $invoice['id'],
                    'reference'      => $reference,
                ],
            ],
            [],
            $this->keyId() . ':' . $this->keySecret()
        );

        if ($response['error'] !== '' || $response['status'] >= 400 || !isset($response['json']['id'])) {
            $message = (string) ($response['json']['error']['description'] ?? $response['error']);
            Logger::error('Razorpay order creation failed', [
                'status'     => $response['status'],
                'message'    => $message,
                'invoice_id' => (int) $invoice['id'],
            ]);

            return PaymentIntent::error(
                $this->key(),
                'Razorpay could not start this payment' . ($message !== '' ? ': ' . $message : '.') . ' Please try another method.'
            );
        }

        $orderId = (string) $response['json']['id'];

        $this->recordInitiate(
            (int) $invoice['id'],
            (int) $invoice['user_id'],
            $reference,
            $orderId,
            $amount,
            $currency,
            ['order_id' => $orderId, 'receipt' => $reference]
        );

        return PaymentIntent::checkoutJs(
            $this->key(),
            self::CHECKOUT,
            [
                'key'         => $this->keyId(),
                'order_id'    => $orderId,
                'amount'      => $this->toMinorUnit($amount, $currency),
                'currency'    => $currency,
                'name'        => (string) SettingService::get('branding.site_name', 'HostFlow'),
                'description' => 'Invoice ' . (string) $invoice['invoice_number'],
                'prefill'     => [
                    'name'    => trim(((string) ($customer['first_name'] ?? '')) . ' ' . ((string) ($customer['last_name'] ?? ''))),
                    'email'   => (string) ($customer['email'] ?? ''),
                    'contact' => (string) ($customer['phone'] ?? ''),
                ],
                'notes'       => ['reference' => $reference],
                'theme'       => ['color' => '#4f46e5'],
                'callback'    => $context['return_url'],
                'cancel'      => $context['cancel_url'],
            ],
            $reference
        );
    }

    public function verifyReturn(array $params): GatewayVerification
    {
        $orderId   = trim((string) ($params['razorpay_order_id'] ?? ''));
        $paymentId = trim((string) ($params['razorpay_payment_id'] ?? ''));
        $signature = trim((string) ($params['razorpay_signature'] ?? ''));

        if ($orderId === '' || $paymentId === '' || $signature === '') {
            return GatewayVerification::notPaid(
                'cancelled',
                'The payment was not completed. Nothing has been charged.'
            );
        }

        // Step 1: checkout signature over "<order_id>|<payment_id>".
        $expected = hash_hmac('sha256', $orderId . '|' . $paymentId, $this->keySecret());
        if (!hash_equals($expected, $signature)) {
            Logger::warning('Razorpay return signature mismatch', ['order_id' => $orderId]);

            return GatewayVerification::invalid(
                'The payment confirmation could not be verified. If you were charged, contact support with your payment id.'
            );
        }

        // Step 2: never trust the browser about status - ask Razorpay directly.
        return $this->fetchAndConfirm($paymentId, $orderId, 'return');
    }

    public function handleWebhook(string $rawBody, array $headers): GatewayVerification
    {
        $secret = $this->webhookSecret();
        if ($secret === '') {
            return GatewayVerification::invalid('No Razorpay webhook secret is configured; the webhook was rejected.');
        }

        $signature = $headers['x-razorpay-signature'] ?? '';
        if ($signature === '') {
            return GatewayVerification::invalid('Missing X-Razorpay-Signature header.');
        }

        // HMAC is computed over the exact bytes received.
        $expected = hash_hmac('sha256', $rawBody, $secret);
        if (!hash_equals($expected, $signature)) {
            return GatewayVerification::invalid('Razorpay webhook signature mismatch.');
        }

        $payload = json_decode($rawBody, true);
        if (!is_array($payload)) {
            return GatewayVerification::invalid('Razorpay webhook body was not valid JSON.');
        }

        $event = (string) ($payload['event'] ?? '');

        // Only these two events mean "money captured".
        if (!in_array($event, ['payment.captured', 'order.paid'], true)) {
            return GatewayVerification::ignore($event, 'Event not relevant to invoice settlement.', ['event' => $event]);
        }

        $entity = $payload['payload']['payment']['entity'] ?? [];
        if (!is_array($entity) || $entity === []) {
            return GatewayVerification::ignore($event, 'Webhook contained no payment entity.', ['event' => $event]);
        }

        $paymentId = (string) ($entity['id'] ?? '');
        $orderId   = (string) ($entity['order_id'] ?? '');
        $reference = (string) ($entity['notes']['reference'] ?? '');

        if ($paymentId === '') {
            return GatewayVerification::ignore($event, 'Webhook payment entity had no id.', ['event' => $event]);
        }

        return $this->confirmFromEntity($entity, $orderId, $reference, $event);
    }

    public function supportsRefund(): bool
    {
        return $this->isConfigured();
    }

    public function refundPayment(array $payment, float $amount, string $reason = ''): GatewayVerification
    {
        $paymentId = (string) $payment['transaction_id'];
        $currency  = strtoupper((string) $payment['currency']);

        $response = $this->httpJson(
            'POST',
            self::API_BASE . '/payments/' . rawurlencode($paymentId) . '/refund',
            [
                'amount' => $this->toMinorUnit(round($amount, 2), $currency),
                'notes'  => ['reason' => substr($reason, 0, 200)],
            ],
            [],
            $this->keyId() . ':' . $this->keySecret()
        );

        if ($response['error'] !== '' || $response['status'] >= 400 || !isset($response['json']['id'])) {
            $message = (string) ($response['json']['error']['description'] ?? $response['error']);

            return GatewayVerification::error('Razorpay refund failed: ' . ($message !== '' ? $message : 'unknown error'));
        }

        return GatewayVerification::paid(
            (int) $payment['invoice_id'],
            (string) $response['json']['id'],
            $amount,
            $currency,
            'Refund accepted by Razorpay.',
            'refund',
            ['refund_id' => (string) $response['json']['id']]
        );
    }

    // -----------------------------------------------------------------------

    private function fetchAndConfirm(string $paymentId, string $orderId, string $source): GatewayVerification
    {
        $response = $this->httpJson(
            'GET',
            self::API_BASE . '/payments/' . rawurlencode($paymentId),
            [],
            [],
            $this->keyId() . ':' . $this->keySecret()
        );

        if ($response['error'] !== '' || $response['status'] >= 400 || $response['json'] === []) {
            Logger::error('Razorpay payment fetch failed', ['payment_id' => $paymentId, 'status' => $response['status']]);

            return GatewayVerification::error(
                'We could not confirm this payment with Razorpay yet. If you were charged, it will be applied automatically '
                . 'when Razorpay notifies us.'
            );
        }

        $entity    = $response['json'];
        $reference = (string) ($entity['notes']['reference'] ?? '');

        return $this->confirmFromEntity($entity, $orderId !== '' ? $orderId : (string) ($entity['order_id'] ?? ''), $reference, $source);
    }

    /**
     * @param array<string,mixed> $entity Razorpay payment entity
     */
    private function confirmFromEntity(array $entity, string $orderId, string $reference, string $event): GatewayVerification
    {
        $paymentId = (string) ($entity['id'] ?? '');
        $status    = (string) ($entity['status'] ?? '');
        $currency  = strtoupper((string) ($entity['currency'] ?? SettingService::get('billing.currency', 'INR')));
        $amount    = $this->fromMinorUnit((int) ($entity['amount'] ?? 0), $currency);

        $invoiceId = $this->resolveInvoiceId($orderId, $reference);
        if ($invoiceId === 0) {
            $invoiceId = (int) ($entity['notes']['invoice_id'] ?? 0);
        }

        $sanitised = [
            'payment_id' => $paymentId,
            'order_id'   => $orderId,
            'status'     => $status,
            'method'     => (string) ($entity['method'] ?? ''),
            'amount'     => $amount,
            'currency'   => $currency,
        ];

        if (!in_array($status, ['captured', 'authorized'], true)) {
            $this->recordObservation(
                $invoiceId,
                'verification',
                $orderId,
                $paymentId,
                $amount,
                $currency,
                $status,
                'Razorpay reported status ' . $status,
                $sanitised
            );

            return GatewayVerification::notPaid(
                $status === 'failed' ? 'failed' : 'pending',
                $status === 'failed'
                    ? 'Razorpay reported that the payment failed. Nothing has been charged.'
                    : 'Razorpay has not captured this payment yet. It will be applied automatically once it settles.',
                $invoiceId,
                $paymentId,
                $event,
                $sanitised
            );
        }

        if ($invoiceId === 0) {
            Logger::error('Razorpay payment could not be matched to an invoice', ['payment_id' => $paymentId]);

            return GatewayVerification::error(
                'This payment could not be matched to an invoice. Support has been notified with the payment id.'
            );
        }

        $invoice = (new InvoiceRepository())->find($invoiceId);
        if ($invoice === null) {
            return GatewayVerification::error('The invoice for this payment no longer exists.');
        }

        $amountCheck = $this->verifyAmount($invoice, $amount);
        $this->recordObservation(
            $invoiceId,
            'payment',
            $orderId,
            $paymentId,
            $amount,
            $currency,
            $status,
            $amountCheck['ok'] ? 'Payment verified with Razorpay.' : $amountCheck['message'],
            $sanitised
        );

        if (!$amountCheck['ok']) {
            // Under-payment: still recorded, but the caller keeps the invoice open.
            return GatewayVerification::paid(
                $invoiceId,
                $paymentId,
                $amount,
                $currency,
                'Partial payment received. ' . $amountCheck['message'],
                $event,
                $sanitised
            );
        }

        return GatewayVerification::paid(
            $invoiceId,
            $paymentId,
            $amount,
            $currency,
            'Payment confirmed by Razorpay.',
            $event,
            $sanitised
        );
    }

    private function toMinorUnit(float $amount, string $currency): int
    {
        if (in_array(strtoupper($currency), self::ZERO_DECIMAL, true)) {
            return (int) round($amount);
        }

        return (int) round($amount * 100);
    }

    private function fromMinorUnit(int $amount, string $currency): float
    {
        if (in_array(strtoupper($currency), self::ZERO_DECIMAL, true)) {
            return (float) $amount;
        }

        return round($amount / 100, 2);
    }
}
