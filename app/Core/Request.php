<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Immutable-ish wrapper over the current HTTP request.
 *
 * Nothing here trusts input: every accessor returns raw data that must still be
 * validated (Validator) and escaped on output (e()).
 */
final class Request
{
    /** @var array<string,mixed> */
    private array $query;

    /** @var array<string,mixed> */
    private array $body;

    /** @var array<string,mixed>|null */
    private ?array $json = null;

    /** @var array<string,mixed> */
    private array $files;

    private string $method;

    private string $path;

    /** @var array<string,string> */
    private array $routeParams = [];

    public function __construct()
    {
        $this->query  = $_GET ?? [];
        $this->body   = $_POST ?? [];
        $this->files  = $_FILES ?? [];
        $this->method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $this->path   = self::resolvePath();
    }

    private static function resolvePath(): string
    {
        $uri  = $_SERVER['REQUEST_URI'] ?? '/';
        $path = parse_url($uri, PHP_URL_PATH);
        $path = is_string($path) ? $path : '/';

        // Support installation in a subdirectory: strip the script's directory.
        $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
        if ($scriptDir !== '/' && $scriptDir !== '' && str_starts_with($path, $scriptDir)) {
            $path = substr($path, strlen($scriptDir));
        }

        $path = '/' . trim((string) $path, '/');

        return $path === '//' ? '/' : $path;
    }

    public function method(): string
    {
        // Allow method spoofing from HTML forms (_method=DELETE/PUT).
        if ($this->method === 'POST') {
            $spoof = strtoupper((string) ($this->body['_method'] ?? ''));
            if (in_array($spoof, ['PUT', 'PATCH', 'DELETE'], true)) {
                return $spoof;
            }
        }

        return $this->method;
    }

    public function realMethod(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function isPost(): bool
    {
        return $this->method === 'POST';
    }

    public function isAjax(): bool
    {
        return strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
            || str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    /** @return array<string,mixed> */
    public function queryAll(): array
    {
        return $this->query;
    }

    public function post(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $default;
    }

    /** @return array<string,mixed> */
    public function all(): array
    {
        return array_merge($this->query, $this->body, $this->json() ?: []);
    }

    /**
     * Trimmed string input. Returns '' when missing so validators can decide.
     */
    public function string(string $key, string $default = ''): string
    {
        $value = $this->all()[$key] ?? $default;
        if (is_array($value)) {
            return $default;
        }

        return trim((string) $value);
    }

    public function int(string $key, int $default = 0): int
    {
        $value = $this->all()[$key] ?? null;

        return is_numeric($value) ? (int) $value : $default;
    }

    public function float(string $key, float $default = 0.0): float
    {
        $value = $this->all()[$key] ?? null;

        return is_numeric($value) ? (float) $value : $default;
    }

    public function bool(string $key): bool
    {
        $value = $this->all()[$key] ?? null;

        return in_array($value, [1, '1', true, 'true', 'on', 'yes'], true);
    }

    /** @return list<string> */
    public function stringList(string $key): array
    {
        $value = $this->all()[$key] ?? [];
        if (!is_array($value)) {
            return [];
        }

        return array_values(array_map(static fn ($v): string => trim((string) $v), $value));
    }

    /** @return array<string,mixed> */
    public function json(): array
    {
        if ($this->json === null) {
            $raw = file_get_contents('php://input');
            if ($raw === false || $raw === '') {
                $this->json = [];
            } else {
                $decoded    = json_decode($raw, true);
                $this->json = is_array($decoded) ? $decoded : [];
            }
        }

        return $this->json;
    }

    public function rawBody(): string
    {
        $raw = file_get_contents('php://input');

        return $raw === false ? '' : $raw;
    }

    public function header(string $name): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));

        return isset($_SERVER[$key]) ? (string) $_SERVER[$key] : null;
    }

    /** @return array<string,mixed>|null */
    public function file(string $key): ?array
    {
        $file = $this->files[$key] ?? null;

        return is_array($file) ? $file : null;
    }

    /** @return list<array<string,mixed>> */
    public function fileList(string $key): array
    {
        $file = $this->files[$key] ?? null;
        if (!is_array($file) || !isset($file['name'])) {
            return [];
        }
        if (!is_array($file['name'])) {
            return [$file];
        }
        $out = [];
        foreach (array_keys($file['name']) as $i) {
            $out[] = [
                'name'     => $file['name'][$i],
                'type'     => $file['type'][$i] ?? '',
                'tmp_name' => $file['tmp_name'][$i] ?? '',
                'error'    => $file['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                'size'     => $file['size'][$i] ?? 0,
            ];
        }

        return $out;
    }

    /** @param array<string,string> $params */
    public function setRouteParams(array $params): void
    {
        $this->routeParams = $params;
    }

    public function routeParam(string $key, ?string $default = null): ?string
    {
        return $this->routeParams[$key] ?? $default;
    }

    public function routeInt(string $key): int
    {
        return (int) ($this->routeParams[$key] ?? 0);
    }

    public static function clientIp(): string
    {
        // Only trust proxy headers when the deployment declares a trusted proxy.
        if ((bool) Config::get('app.trust_proxy', false)) {
            foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR'] as $header) {
                $value = $_SERVER[$header] ?? '';
                if (is_string($value) && $value !== '') {
                    $candidate = trim(explode(',', $value)[0]);
                    if (filter_var($candidate, FILTER_VALIDATE_IP) !== false) {
                        return $candidate;
                    }
                }
            }
        }
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

        return filter_var($ip, FILTER_VALIDATE_IP) !== false ? (string) $ip : '0.0.0.0';
    }

    public static function userAgent(): string
    {
        return substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500);
    }

    public function isSecure(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    }
}
