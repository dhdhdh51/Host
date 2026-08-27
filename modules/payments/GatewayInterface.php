<?php

declare(strict_types=1);

namespace Modules\Payments;

/**
 * Contract for every payment gateway driver.
 *
 * The billing core knows nothing about any specific provider: it asks for a
 * PaymentIntent to send the customer to, and it trusts only what comes back
 * through verifyReturn()/handleWebhook(), both of which perform server-side
 * verification. Adding a gateway means adding one class plus its settings keys.
 */
interface GatewayInterface
{
    /** Stable machine key stored on payments.gateway (e.g. "razorpay"). */
    public function key(): string;

    /** Customer facing label. */
    public function label(): string;

    public function isEnabled(): bool;

    /** True when the gateway is configured well enough to accept a payment. */
    public function isConfigured(): bool;

    /**
     * Prepares a payment attempt.
     *
     * @param array{invoice:array<string,mixed>,customer:array<string,mixed>,return_url:string,cancel_url:string,webhook_url:string} $context
     */
    public function initiatePayment(array $context): PaymentIntent;

    /**
     * Handles the customer's return from the gateway.
     *
     * Implementations MUST NOT trust status flags in the returned parameters
     * alone: they verify a signature and/or re-query the gateway server-side.
     *
     * @param array<string,mixed> $params query/post parameters from the browser
     */
    public function verifyReturn(array $params): GatewayVerification;

    /**
     * Handles a server-to-server webhook.
     *
     * @param string                $rawBody exact bytes received
     * @param array<string,string>  $headers lower-cased header names
     */
    public function handleWebhook(string $rawBody, array $headers): GatewayVerification;

    public function supportsRefund(): bool;

    /**
     * @param array<string,mixed> $payment row from `payments`
     */
    public function refundPayment(array $payment, float $amount, string $reason = ''): GatewayVerification;
}
