<?php

declare(strict_types=1);

namespace Modules\Payments;

/**
 * Verified outcome of a gateway interaction.
 *
 * `paid` is only ever true when the gateway itself confirmed the money moved -
 * a signature validated against the raw body, or a server-to-server status
 * query. Browser supplied "status=success" never sets it.
 */
final class GatewayVerification
{
    /**
     * @param array<string,mixed> $raw sanitised gateway payload for logging
     */
    private function __construct(
        public readonly bool $paid,
        public readonly string $status,
        public readonly string $message,
        public readonly int $invoiceId = 0,
        public readonly string $transactionId = '',
        public readonly float $amount = 0.0,
        public readonly string $currency = '',
        public readonly string $event = '',
        public readonly bool $signatureValid = false,
        public readonly array $raw = [],
        public readonly bool $ignored = false
    ) {
    }

    /**
     * @param array<string,mixed> $raw
     */
    public static function paid(
        int $invoiceId,
        string $transactionId,
        float $amount,
        string $currency,
        string $message = 'Payment confirmed by the gateway.',
        string $event = '',
        array $raw = []
    ): self {
        return new self(true, 'paid', $message, $invoiceId, $transactionId, $amount, $currency, $event, true, $raw);
    }

    /**
     * Gateway responded, but the payment did not succeed (cancelled, failed).
     *
     * @param array<string,mixed> $raw
     */
    public static function notPaid(
        string $status,
        string $message,
        int $invoiceId = 0,
        string $transactionId = '',
        string $event = '',
        array $raw = []
    ): self {
        return new self(false, $status, $message, $invoiceId, $transactionId, 0.0, '', $event, true, $raw);
    }

    /**
     * Signature/authenticity check failed - treat as hostile input.
     *
     * @param array<string,mixed> $raw
     */
    public static function invalid(string $message, array $raw = []): self
    {
        return new self(false, 'invalid_signature', $message, 0, '', 0.0, '', '', false, $raw);
    }

    /**
     * A well-formed webhook we deliberately do not act on (e.g. a refund
     * notification, or an event type we do not handle).
     *
     * @param array<string,mixed> $raw
     */
    public static function ignore(string $event, string $message, array $raw = []): self
    {
        return new self(false, 'ignored', $message, 0, '', 0.0, '', $event, true, $raw, true);
    }

    public static function error(string $message): self
    {
        return new self(false, 'error', $message);
    }
}
