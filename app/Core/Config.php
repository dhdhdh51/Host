<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Static configuration registry loaded from config/config.php (created by the installer).
 *
 * Only bootstrap-level values live here (db credentials, app url, encryption key).
 * Everything an administrator can change at runtime lives in the `settings` table
 * and is read through SettingService.
 */
final class Config
{
    /** @var array<string,mixed> */
    private static array $items = [];

    private static bool $loaded = false;

    public static function load(string $file): void
    {
        if (is_file($file)) {
            /** @var array<string,mixed> $config */
            $config       = require $file;
            self::$items  = is_array($config) ? $config : [];
            self::$loaded = true;
        }
    }

    public static function loaded(): bool
    {
        return self::$loaded;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $value = self::$items;
        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }

    public static function set(string $key, mixed $value): void
    {
        $segments = explode('.', $key);
        $ref      = &self::$items;
        foreach ($segments as $segment) {
            if (!isset($ref[$segment]) || !is_array($ref[$segment])) {
                $ref[$segment] = [];
            }
            $ref = &$ref[$segment];
        }
        $ref = $value;
    }

    /** @return array<string,mixed> */
    public static function all(): array
    {
        return self::$items;
    }
}
