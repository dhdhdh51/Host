<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Session handling with secure cookie flags, periodic ID regeneration and
 * fingerprint binding (IP prefix + user agent) to reduce session hijacking.
 */
final class Session
{
    private const REGENERATE_EVERY = 900; // seconds

    private static bool $started = false;

    public static function start(): void
    {
        if (self::$started || session_status() === PHP_SESSION_ACTIVE) {
            self::$started = true;

            return;
        }

        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

        session_name((string) Config::get('session.name', 'hostflow_session'));
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', (string) (int) Config::get('session.lifetime', 7200));

        session_start();
        self::$started = true;

        self::enforceFingerprint();
        self::rotateIfStale();
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function put(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function has(string $key): bool
    {
        return isset($_SESSION[$key]);
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public static function all(): array
    {
        return $_SESSION ?? [];
    }

    public static function flash(string $type, string $message): void
    {
        $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
    }

    /** @return list<array{type:string,message:string}> */
    public static function pullFlash(): array
    {
        $flash = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);

        return $flash;
    }

    /**
     * @param array<string,string> $errors
     * @param array<string,mixed>  $input
     */
    public static function flashErrors(array $errors, array $input = []): void
    {
        $_SESSION['_errors']    = $errors;
        $_SESSION['_old_input'] = self::stripSensitive($input);
    }

    public static function clearValidation(): void
    {
        unset($_SESSION['_errors'], $_SESSION['_old_input']);
    }

    public static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
            $_SESSION['_regenerated_at'] = time();
        }
    }

    public static function destroy(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                setcookie(session_name(), '', [
                    'expires'  => time() - 42000,
                    'path'     => $params['path'],
                    'domain'   => $params['domain'],
                    'secure'   => (bool) $params['secure'],
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }
            session_destroy();
        }
        self::$started = false;
    }

    public static function fingerprint(): string
    {
        $ip    = Request::clientIp();
        $parts = explode('.', $ip);
        // Only bind the /16 so mobile networks changing the last octets do not log users out.
        $prefix = count($parts) === 4 ? $parts[0] . '.' . $parts[1] : substr($ip, 0, 12);

        return hash('sha256', $prefix . '|' . ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    }

    private static function enforceFingerprint(): void
    {
        $current = self::fingerprint();
        $stored  = $_SESSION['_fingerprint'] ?? null;
        if ($stored === null) {
            $_SESSION['_fingerprint'] = $current;

            return;
        }
        if (!hash_equals((string) $stored, $current)) {
            Logger::warning('Session fingerprint mismatch, session reset', ['ip' => Request::clientIp()]);
            $_SESSION = ['_fingerprint' => $current];
            session_regenerate_id(true);
        }
    }

    private static function rotateIfStale(): void
    {
        $last = (int) ($_SESSION['_regenerated_at'] ?? 0);
        if ($last === 0) {
            $_SESSION['_regenerated_at'] = time();

            return;
        }
        if (time() - $last > self::REGENERATE_EVERY) {
            self::regenerate();
        }
    }

    /**
     * @param  array<string,mixed> $input
     * @return array<string,mixed>
     */
    private static function stripSensitive(array $input): array
    {
        foreach (array_keys($input) as $key) {
            if (str_contains(strtolower((string) $key), 'password') || str_contains(strtolower((string) $key), 'token')) {
                unset($input[$key]);
            }
        }

        return $input;
    }
}
