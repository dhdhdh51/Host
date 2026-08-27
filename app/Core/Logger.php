<?php

declare(strict_types=1);

namespace App\Core;

/**
 * File logger. Rotates daily, redacts anything that looks like a secret.
 */
final class Logger
{
    private const REDACT_KEYS = [
        'password', 'passwd', 'pass', 'adminpass', 'ownerpassword', 'dbpassword',
        'secret', 'token', 'api_token', 'apitoken', 'api_key', 'apikey', 'authorization',
        'salt', 'signature', 'key_secret', 'client_secret', 'smtp_password', 'card',
        'cvv', 'passwordbypass', 'private_key', 'encryption_key',
    ];

    public static function debug(string $message, array $context = []): void
    {
        if ((bool) Config::get('app.debug', false)) {
            self::write('DEBUG', $message, $context);
        }
    }

    public static function info(string $message, array $context = []): void
    {
        self::write('INFO', $message, $context);
    }

    public static function warning(string $message, array $context = []): void
    {
        self::write('WARNING', $message, $context);
    }

    public static function error(string $message, array $context = []): void
    {
        self::write('ERROR', $message, $context);
    }

    public static function critical(string $message, array $context = []): void
    {
        self::write('CRITICAL', $message, $context);
    }

    /**
     * Recursively replaces secret-looking values with [redacted].
     *
     * @param  array<string,mixed> $context
     * @return array<string,mixed>
     */
    public static function redact(array $context): array
    {
        $clean = [];
        foreach ($context as $key => $value) {
            $lower = strtolower((string) $key);
            $isSecret = false;
            foreach (self::REDACT_KEYS as $needle) {
                if (str_contains($lower, $needle)) {
                    $isSecret = true;
                    break;
                }
            }
            if ($isSecret) {
                $clean[$key] = '[redacted]';
                continue;
            }
            if (is_array($value)) {
                $clean[$key] = self::redact($value);
            } elseif (is_scalar($value) || $value === null) {
                $clean[$key] = $value;
            } elseif ($value instanceof \Throwable) {
                $clean[$key] = $value->getMessage();
            } else {
                $clean[$key] = '[object ' . get_debug_type($value) . ']';
            }
        }

        return $clean;
    }

    private static function write(string $level, string $message, array $context): void
    {
        $dir = defined('BASE_PATH') ? BASE_PATH . '/storage/logs' : sys_get_temp_dir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $file = $dir . '/app-' . gmdate('Y-m-d') . '.log';

        $line = sprintf(
            "[%s] %s: %s%s\n",
            gmdate('Y-m-d H:i:s'),
            $level,
            $message,
            $context === [] ? '' : ' ' . json_encode(self::redact($context), JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR)
        );

        @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
    }
}
