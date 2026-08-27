<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Synchroniser-token CSRF protection. Every non-idempotent request that is not
 * an external webhook must present a valid token.
 */
final class Csrf
{
    public const FIELD  = '_token';
    public const HEADER = 'HTTP_X_CSRF_TOKEN';

    public static function token(): string
    {
        $token = Session::get('_csrf_token');
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            Session::put('_csrf_token', $token);
        }

        return $token;
    }

    public static function check(Request $request): bool
    {
        $expected = Session::get('_csrf_token');
        if (!is_string($expected) || $expected === '') {
            return false;
        }

        $provided = $request->post(self::FIELD);
        if (!is_string($provided) || $provided === '') {
            $provided = $_SERVER[self::HEADER] ?? '';
        }
        if (!is_string($provided) || $provided === '') {
            // JSON body submissions from the dashboard fetch() helpers.
            $provided = (string) ($request->json()[self::FIELD] ?? '');
        }

        return $provided !== '' && hash_equals($expected, $provided);
    }

    public static function rotate(): void
    {
        Session::forget('_csrf_token');
        self::token();
    }
}
