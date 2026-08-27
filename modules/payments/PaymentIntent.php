<?php

declare(strict_types=1);

namespace Modules\Payments;

/**
 * How the customer should be taken to the gateway.
 *
 * MODE_REDIRECT_POST - render an auto-submitting form (PayU hosted checkout)
 * MODE_REDIRECT      - plain redirect to a hosted payment page
 * MODE_CHECKOUT_JS   - render the gateway's JS checkout with `config`
 * MODE_INSTRUCTIONS  - no gateway call (bank transfer): show instructions
 * MODE_ERROR         - the attempt could not be prepared
 */
final class PaymentIntent
{
    public const MODE_REDIRECT_POST = 'redirect_post';
    public const MODE_REDIRECT      = 'redirect';
    public const MODE_CHECKOUT_JS   = 'checkout_js';
    public const MODE_INSTRUCTIONS  = 'instructions';
    public const MODE_ERROR         = 'error';

    /**
     * @param array<string,string> $fields form fields for MODE_REDIRECT_POST
     * @param array<string,mixed>  $config options for MODE_CHECKOUT_JS
     */
    private function __construct(
        public readonly string $mode,
        public readonly string $gateway,
        public readonly string $reference = '',
        public readonly string $url = '',
        public readonly array $fields = [],
        public readonly array $config = [],
        public readonly string $message = '',
        public readonly string $scriptUrl = ''
    ) {
    }

    /** @param array<string,string> $fields */
    public static function redirectPost(string $gateway, string $url, array $fields, string $reference): self
    {
        return new self(self::MODE_REDIRECT_POST, $gateway, $reference, $url, $fields);
    }

    public static function redirect(string $gateway, string $url, string $reference): self
    {
        return new self(self::MODE_REDIRECT, $gateway, $reference, $url);
    }

    /** @param array<string,mixed> $config */
    public static function checkoutJs(string $gateway, string $scriptUrl, array $config, string $reference): self
    {
        return new self(self::MODE_CHECKOUT_JS, $gateway, $reference, '', [], $config, '', $scriptUrl);
    }

    public static function instructions(string $gateway, string $message, string $reference = ''): self
    {
        return new self(self::MODE_INSTRUCTIONS, $gateway, $reference, '', [], [], $message);
    }

    public static function error(string $gateway, string $message): self
    {
        return new self(self::MODE_ERROR, $gateway, '', '', [], [], $message);
    }

    public function failed(): bool
    {
        return $this->mode === self::MODE_ERROR;
    }
}
