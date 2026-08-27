<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Authenticated symmetric encryption (AES-256-GCM) for credentials at rest:
 * CyberPanel API passwords/tokens, payment gateway secrets, SMTP password,
 * generated hosting account passwords.
 *
 * The key lives in config/config.php (outside the database) so a database dump
 * alone does not expose provider credentials.
 */
final class Encryption
{
    private const CIPHER  = 'aes-256-gcm';
    private const PREFIX  = 'enc:v1:';
    private const TAG_LEN = 16;

    public static function generateKey(): string
    {
        return base64_encode(random_bytes(32));
    }

    private static function key(): string
    {
        $key = (string) Config::get('app.key', '');
        if ($key === '') {
            throw new RuntimeException('Application encryption key is not configured.');
        }
        $raw = base64_decode($key, true);
        if ($raw === false || strlen($raw) < 32) {
            // Accept non-base64 keys by deriving a 32 byte key from them.
            $raw = hash('sha256', $key, true);
        }

        return substr($raw, 0, 32);
    }

    public static function encrypt(?string $plaintext): ?string
    {
        if ($plaintext === null || $plaintext === '') {
            return $plaintext;
        }
        $iv  = random_bytes(12);
        $tag = '';
        $ct  = openssl_encrypt($plaintext, self::CIPHER, self::key(), OPENSSL_RAW_DATA, $iv, $tag, '', self::TAG_LEN);
        if ($ct === false) {
            throw new RuntimeException('Encryption failed.');
        }

        return self::PREFIX . base64_encode($iv . $tag . $ct);
    }

    public static function decrypt(?string $payload): ?string
    {
        if ($payload === null || $payload === '') {
            return $payload;
        }
        if (!str_starts_with($payload, self::PREFIX)) {
            // Value was stored before encryption was enabled; return as-is.
            return $payload;
        }
        $raw = base64_decode(substr($payload, strlen(self::PREFIX)), true);
        if ($raw === false || strlen($raw) < 12 + self::TAG_LEN) {
            return null;
        }
        $iv  = substr($raw, 0, 12);
        $tag = substr($raw, 12, self::TAG_LEN);
        $ct  = substr($raw, 12 + self::TAG_LEN);

        $plain = openssl_decrypt($ct, self::CIPHER, self::key(), OPENSSL_RAW_DATA, $iv, $tag);

        return $plain === false ? null : $plain;
    }

    public static function isEncrypted(?string $value): bool
    {
        return $value !== null && str_starts_with($value, self::PREFIX);
    }

    /**
     * Constant-time comparison helper for signatures/tokens.
     */
    public static function hashEquals(string $known, string $given): bool
    {
        return hash_equals($known, $given);
    }
}
