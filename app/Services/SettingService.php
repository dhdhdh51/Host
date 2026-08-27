<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Encryption;
use App\Core\Logger;

/**
 * Runtime settings, read from the `settings` table.
 *
 * All values load once per request into a static cache. Values flagged
 * is_encrypted are transparently decrypted on read and encrypted on write, so
 * gateway/SMTP secrets are never stored in clear text.
 */
final class SettingService
{
    /** @var array<string,array{value:string|null,type:string,encrypted:bool}>|null */
    private static ?array $cache = null;

    public static function flush(): void
    {
        self::$cache = null;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = self::load();
        if (!isset($all[$key])) {
            return $default;
        }

        $row   = $all[$key];
        $value = $row['value'];

        if ($row['encrypted'] && $value !== null && $value !== '') {
            $value = Encryption::decrypt($value);
        }

        if ($value === null || $value === '') {
            // An empty stored value still beats a null default for strings,
            // but callers usually want the default when nothing is configured.
            return $value === '' && $default !== null ? $default : ($value ?? $default);
        }

        return self::cast($value, $row['type']);
    }

    public static function has(string $key): bool
    {
        return isset(self::load()[$key]);
    }

    /**
     * @return array<string,mixed> decrypted, cast values for a settings group
     */
    public static function group(string $group): array
    {
        $out = [];
        foreach (self::load() as $key => $row) {
            if (str_starts_with($key, $group . '.')) {
                $out[$key] = self::get($key);
            }
        }

        return $out;
    }

    /**
     * @return list<array<string,mixed>> raw rows (encrypted values masked)
     */
    public static function describeGroup(string $group): array
    {
        $rows = Database::instance()->select(
            'SELECT setting_key, setting_value, value_type, is_encrypted, label, description
             FROM settings WHERE group_name = ? ORDER BY id',
            [$group]
        );

        foreach ($rows as &$row) {
            if ((int) $row['is_encrypted'] === 1) {
                // Never echo a secret back into an HTML form.
                $row['setting_value'] = ($row['setting_value'] ?? '') !== '' ? '********' : '';
                $row['is_set']        = ($row['setting_value'] ?? '') !== '';
            } else {
                $row['is_set'] = true;
            }
        }
        unset($row);

        /** @var list<array<string,mixed>> $rows */
        return $rows;
    }

    public static function set(string $key, mixed $value, ?string $type = null, ?bool $encrypted = null): void
    {
        $all      = self::load();
        $existing = $all[$key] ?? null;
        $type     = $type ?? ($existing['type'] ?? 'string');
        $isEnc    = $encrypted ?? ($existing['encrypted'] ?? false);

        if (is_bool($value)) {
            $stored = $value ? '1' : '0';
        } elseif (is_array($value)) {
            $stored = (string) json_encode($value, JSON_UNESCAPED_SLASHES);
        } else {
            $stored = (string) $value;
        }

        if ($isEnc && $stored !== '') {
            $stored = (string) Encryption::encrypt($stored);
        }

        $group = explode('.', $key)[0];

        Database::instance()->upsert(
            'settings',
            [
                'group_name'    => $group,
                'setting_key'   => $key,
                'setting_value' => $stored,
                'value_type'    => $type,
                'is_encrypted'  => $isEnc ? 1 : 0,
            ],
            ['setting_value', 'value_type', 'is_encrypted']
        );

        self::$cache[$key] = ['value' => $stored, 'type' => $type, 'encrypted' => $isEnc];
    }

    /**
     * Bulk update from an admin form. Encrypted values are skipped when the
     * submitted value is the masked placeholder (operator left it untouched).
     *
     * @param array<string,mixed> $values
     */
    public static function setMany(array $values): void
    {
        $all = self::load();
        foreach ($values as $key => $value) {
            $meta = $all[$key] ?? null;
            if ($meta !== null && $meta['encrypted'] && (is_string($value) && ($value === '********' || $value === ''))) {
                continue;
            }
            self::set($key, $value);
        }
    }

    /**
     * @return array<string,array{value:string|null,type:string,encrypted:bool}>
     */
    private static function load(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        self::$cache = [];
        try {
            $rows = Database::instance()->select('SELECT setting_key, setting_value, value_type, is_encrypted FROM settings');
        } catch (\Throwable $e) {
            // During installation the table does not exist yet.
            Logger::debug('Settings unavailable', ['error' => $e->getMessage()]);

            return self::$cache;
        }

        foreach ($rows as $row) {
            self::$cache[(string) $row['setting_key']] = [
                'value'     => $row['setting_value'] === null ? null : (string) $row['setting_value'],
                'type'      => (string) $row['value_type'],
                'encrypted' => (int) $row['is_encrypted'] === 1,
            ];
        }

        return self::$cache;
    }

    private static function cast(string $value, string $type): mixed
    {
        return match ($type) {
            'integer' => (int) $value,
            'decimal' => (float) $value,
            'boolean' => in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true),
            'json'    => self::decodeJson($value),
            default   => $value,
        };
    }

    private static function decodeJson(string $value): mixed
    {
        $decoded = json_decode($value, true);

        return $decoded === null ? [] : $decoded;
    }

    /**
     * Atomically reserves the next invoice number so two concurrent payment
     * callbacks cannot mint the same one.
     */
    public static function nextSequence(string $key, int $start = 1000): int
    {
        $db = Database::instance();

        return $db->transaction(static function (Database $db) use ($key, $start): int {
            $row = $db->selectOne(
                'SELECT setting_value FROM settings WHERE setting_key = ? FOR UPDATE',
                [$key]
            );

            if ($row === null) {
                $db->insert('settings', [
                    'group_name'    => explode('.', $key)[0],
                    'setting_key'   => $key,
                    'setting_value' => (string) ($start + 1),
                    'value_type'    => 'integer',
                ]);
                self::flush();

                return $start;
            }

            $current = (int) $row['setting_value'];
            $db->update('settings', ['setting_value' => (string) ($current + 1)], 'setting_key = :k', ['k' => $key]);
            self::flush();

            return $current;
        });
    }
}
