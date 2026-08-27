<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Database backed rate limiter (works on shared hosting without APCu/Redis).
 *
 * Used for: login, registration, password reset, webhook replay abuse,
 * ticket creation and coupon validation attempts.
 */
final class RateLimiter
{
    /**
     * Returns true when the action is allowed and records the hit.
     */
    public static function attempt(string $key, int $maxAttempts, int $decaySeconds): bool
    {
        return self::hits($key, $decaySeconds, true) <= $maxAttempts;
    }

    public static function tooManyAttempts(string $key, int $maxAttempts, int $decaySeconds): bool
    {
        return self::hits($key, $decaySeconds, false) >= $maxAttempts;
    }

    public static function clear(string $key): void
    {
        try {
            Database::instance()->delete('rate_limits', 'rate_key = ?', [self::normalise($key)]);
        } catch (\Throwable $e) {
            Logger::warning('Rate limit clear failed', ['error' => $e->getMessage()]);
        }
    }

    public static function availableIn(string $key): int
    {
        try {
            $row = Database::instance()->selectOne(
                'SELECT expires_at FROM rate_limits WHERE rate_key = ?',
                [self::normalise($key)]
            );
        } catch (\Throwable) {
            return 0;
        }
        if ($row === null) {
            return 0;
        }
        $seconds = strtotime((string) $row['expires_at']) - time();

        return max(0, $seconds);
    }

    private static function hits(string $key, int $decaySeconds, bool $increment): int
    {
        $key = self::normalise($key);
        try {
            $db = Database::instance();
            $db->query('DELETE FROM rate_limits WHERE expires_at < UTC_TIMESTAMP()');

            $row = $db->selectOne('SELECT hits FROM rate_limits WHERE rate_key = ?', [$key]);
            if ($row === null) {
                if ($increment) {
                    $db->query(
                        'INSERT INTO rate_limits (rate_key, hits, expires_at) VALUES (?, 1, DATE_ADD(UTC_TIMESTAMP(), INTERVAL ? SECOND))
                         ON DUPLICATE KEY UPDATE hits = hits + 1',
                        [$key, $decaySeconds]
                    );

                    return 1;
                }

                return 0;
            }

            if ($increment) {
                $db->query('UPDATE rate_limits SET hits = hits + 1 WHERE rate_key = ?', [$key]);

                return (int) $row['hits'] + 1;
            }

            return (int) $row['hits'];
        } catch (\Throwable $e) {
            // A limiter failure must never lock legitimate users out of the app.
            Logger::warning('Rate limiter unavailable', ['error' => $e->getMessage()]);

            return 0;
        }
    }

    private static function normalise(string $key): string
    {
        return substr(hash('sha256', $key), 0, 64);
    }
}
