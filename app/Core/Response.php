<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Response value object. Controllers return one of these; the kernel sends it.
 */
final class Response
{
    private string $body;

    private int $status;

    /** @var array<string,string> */
    private array $headers;

    /**
     * @param array<string,string> $headers
     */
    public function __construct(string $body = '', int $status = 200, array $headers = [])
    {
        $this->body    = $body;
        $this->status  = $status;
        $this->headers = $headers;
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($body, $status, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /**
     * @param array<string,mixed>|list<mixed> $data
     */
    public static function json(array $data, int $status = 200): self
    {
        return new self(
            (string) json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR),
            $status,
            ['Content-Type' => 'application/json; charset=UTF-8']
        );
    }

    public static function redirect(string $to, int $status = 302): self
    {
        $location = str_starts_with($to, 'http://') || str_starts_with($to, 'https://') ? $to : url($to);

        return new self('', $status, ['Location' => $location]);
    }

    /**
     * Redirect back to the referring page when it belongs to this application.
     */
    public static function back(string $fallback = '/'): self
    {
        $referer = $_SERVER['HTTP_REFERER'] ?? '';
        $appHost = parse_url(url('/'), PHP_URL_HOST);
        $refHost = is_string($referer) && $referer !== '' ? parse_url($referer, PHP_URL_HOST) : null;

        if ($refHost !== null && $refHost === $appHost) {
            return new self('', 302, ['Location' => $referer]);
        }

        return self::redirect($fallback);
    }

    public static function download(string $content, string $filename, string $mime = 'application/octet-stream'): self
    {
        $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) ?? 'download';

        return new self($content, 200, [
            'Content-Type'              => $mime,
            'Content-Disposition'       => 'attachment; filename="' . $safe . '"',
            'Content-Length'            => (string) strlen($content),
            'X-Content-Type-Options'    => 'nosniff',
            'Cache-Control'             => 'private, no-store',
        ]);
    }

    public static function noContent(): self
    {
        return new self('', 204);
    }

    public function withHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;

        return $this;
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    /** @return array<string,string> */
    public function headers(): array
    {
        return $this->headers;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            foreach ($this->headers as $name => $value) {
                header($name . ': ' . $value, true);
            }
        }
        echo $this->body;
    }
}
