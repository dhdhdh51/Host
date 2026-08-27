<?php

declare(strict_types=1);

namespace Modules\CyberPanel;

/**
 * Outcome of a control panel API call.
 *
 * `message` is always safe to store and show to staff; it never contains
 * credentials because the client sanitises before constructing this.
 */
final class PanelResult
{
    /**
     * @param array<string,mixed> $data       parsed response payload
     * @param array<string,mixed> $meta       diagnostics (endpoint, duration, http status)
     */
    private function __construct(
        public readonly bool $success,
        public readonly string $message,
        public readonly array $data = [],
        public readonly array $meta = [],
        public readonly bool $retryable = false
    ) {
    }

    /**
     * @param array<string,mixed> $data
     * @param array<string,mixed> $meta
     */
    public static function ok(string $message = 'OK', array $data = [], array $meta = []): self
    {
        return new self(true, $message, $data, $meta, false);
    }

    /**
     * @param array<string,mixed> $data
     * @param array<string,mixed> $meta
     */
    public static function fail(string $message, array $data = [], array $meta = [], bool $retryable = false): self
    {
        return new self(false, $message === '' ? 'The control panel returned an unknown error.' : $message, $data, $meta, $retryable);
    }

    public function value(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }

    /**
     * Message trimmed for storing in a VARCHAR column.
     */
    public function shortMessage(int $length = 480): string
    {
        return mb_substr($this->message, 0, $length);
    }
}
