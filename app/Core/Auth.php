<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Session based authentication + RBAC.
 *
 * Permissions are resolved once per request from role_permissions and cached in
 * memory (not in the session) so a permission change by the super admin takes
 * effect on the staff member's next request.
 */
final class Auth
{
    private const SESSION_KEY = '_auth_user_id';

    /** @var array<string,mixed>|null */
    private static ?array $user = null;

    /** @var list<string>|null */
    private static ?array $permissions = null;

    private static bool $resolved = false;

    public static function login(int $userId, bool $regenerate = true): void
    {
        if ($regenerate) {
            Session::regenerate();
        }
        Session::put(self::SESSION_KEY, $userId);
        Session::put('_auth_login_at', time());
        self::$user        = null;
        self::$permissions = null;
        self::$resolved    = false;
    }

    public static function logout(): void
    {
        Session::forget(self::SESSION_KEY);
        Session::forget('_auth_login_at');
        self::$user        = null;
        self::$permissions = null;
        self::$resolved    = true;
        Session::destroy();
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function id(): ?int
    {
        $user = self::user();

        return $user === null ? (int) null : (int) $user['id'];
    }

    /** @return array<string,mixed>|null */
    public static function user(): ?array
    {
        if (self::$resolved) {
            return self::$user;
        }
        self::$resolved = true;

        $id = Session::get(self::SESSION_KEY);
        if (!is_int($id) && !ctype_digit((string) $id)) {
            return self::$user = null;
        }

        try {
            $row = Database::instance()->selectOne(
                'SELECT u.*, r.slug AS role_slug, r.name AS role_name
                 FROM users u
                 LEFT JOIN roles r ON r.id = u.role_id
                 WHERE u.id = ? LIMIT 1',
                [(int) $id]
            );
        } catch (\Throwable $e) {
            Logger::error('Auth user lookup failed', ['error' => $e->getMessage()]);

            return self::$user = null;
        }

        if ($row === null) {
            Session::forget(self::SESSION_KEY);

            return self::$user = null;
        }

        // A suspended/closed account loses access immediately, mid-session.
        if (!in_array((string) $row['status'], ['active', 'pending'], true)) {
            Session::forget(self::SESSION_KEY);

            return self::$user = null;
        }

        return self::$user = $row;
    }

    public static function refresh(): void
    {
        self::$user        = null;
        self::$permissions = null;
        self::$resolved    = false;
    }

    public static function isCustomer(): bool
    {
        $user = self::user();

        return $user !== null && $user['type'] === 'customer';
    }

    public static function isStaff(): bool
    {
        $user = self::user();

        return $user !== null && in_array((string) $user['type'], ['admin', 'staff'], true);
    }

    public static function isSuperAdmin(): bool
    {
        $user = self::user();

        return $user !== null && (string) $user['type'] === 'admin' && (string) ($user['role_slug'] ?? '') === 'super-admin';
    }

    public static function emailVerified(): bool
    {
        $user = self::user();

        return $user !== null && !empty($user['email_verified_at']);
    }

    /** @return list<string> */
    public static function permissions(): array
    {
        if (self::$permissions !== null) {
            return self::$permissions;
        }
        $user = self::user();
        if ($user === null) {
            return self::$permissions = [];
        }
        if (self::isSuperAdmin()) {
            return self::$permissions = ['*'];
        }
        if ((int) ($user['role_id'] ?? 0) === 0) {
            return self::$permissions = [];
        }

        try {
            $rows = Database::instance()->select(
                'SELECT p.name FROM role_permissions rp
                 INNER JOIN permissions p ON p.id = rp.permission_id
                 WHERE rp.role_id = ?',
                [(int) $user['role_id']]
            );
        } catch (\Throwable $e) {
            Logger::error('Permission lookup failed', ['error' => $e->getMessage()]);

            return self::$permissions = [];
        }

        return self::$permissions = array_map(static fn (array $r): string => (string) $r['name'], $rows);
    }

    public static function can(string $permission): bool
    {
        $permissions = self::permissions();
        if (in_array('*', $permissions, true)) {
            return true;
        }
        if (in_array($permission, $permissions, true)) {
            return true;
        }
        // `orders.manage` implies `orders.view`.
        if (str_ends_with($permission, '.view')) {
            $module = substr($permission, 0, -5);
            foreach (['.manage', '.edit', '.reply'] as $suffix) {
                if (in_array($module . $suffix, $permissions, true)) {
                    return true;
                }
            }
        }

        return false;
    }

    public static function canAny(string ...$permissions): bool
    {
        foreach ($permissions as $permission) {
            if (self::can($permission)) {
                return true;
            }
        }

        return false;
    }

    public static function fullName(): string
    {
        $user = self::user();
        if ($user === null) {
            return 'Guest';
        }

        return trim(((string) $user['first_name']) . ' ' . ((string) $user['last_name']));
    }

    public static function verifyPassword(string $plain, string $hash): bool
    {
        return password_verify($plain, $hash);
    }

    public static function hashPassword(string $plain): string
    {
        return password_hash($plain, PASSWORD_DEFAULT);
    }

    /**
     * Rehash on login when the cost/algorithm changed.
     */
    public static function rehashIfNeeded(int $userId, string $plain, string $hash): void
    {
        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            try {
                Database::instance()->update('users', ['password' => self::hashPassword($plain)], 'id = :id', ['id' => $userId]);
            } catch (\Throwable $e) {
                Logger::warning('Password rehash failed', ['error' => $e->getMessage()]);
            }
        }
    }
}
