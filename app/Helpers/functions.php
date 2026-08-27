<?php
/**
 * Global helper functions.
 *
 * Deliberately small: anything with real logic lives in a class.
 */

use App\Core\Config;
use App\Core\Csrf;
use App\Core\Session;
use App\Core\View;
use App\Services\SettingService;

if (!function_exists('e')) {
    /**
     * Escape for HTML output. Every dynamic value printed in a template must go through this.
     */
    function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('config')) {
    function config(string $key, mixed $default = null): mixed
    {
        return Config::get($key, $default);
    }
}

if (!function_exists('setting')) {
    function setting(string $key, mixed $default = null): mixed
    {
        return SettingService::get($key, $default);
    }
}

if (!function_exists('base_path')) {
    function base_path(string $path = ''): string
    {
        return rtrim(BASE_PATH, '/') . ($path !== '' ? '/' . ltrim($path, '/') : '');
    }
}

if (!function_exists('storage_path')) {
    function storage_path(string $path = ''): string
    {
        return base_path('storage' . ($path !== '' ? '/' . ltrim($path, '/') : ''));
    }
}

if (!function_exists('url')) {
    /**
     * Absolute application URL. Never build URLs from user input.
     */
    function url(string $path = ''): string
    {
        $base = rtrim((string) Config::get('app.url', ''), '/');
        if ($base === '') {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $base   = $scheme . '://' . $host;
        }

        return $base . ($path !== '' ? '/' . ltrim($path, '/') : '');
    }
}

if (!function_exists('asset')) {
    function asset(string $path): string
    {
        return url('public/assets/' . ltrim($path, '/'));
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return Csrf::token();
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="' . Csrf::FIELD . '" value="' . e(Csrf::token()) . '">';
    }
}

if (!function_exists('old')) {
    function old(string $key, mixed $default = ''): mixed
    {
        $old = Session::get('_old_input', []);

        return $old[$key] ?? $default;
    }
}

if (!function_exists('errors')) {
    function errors(): array
    {
        return Session::get('_errors', []);
    }
}

if (!function_exists('error_for')) {
    function error_for(string $field): ?string
    {
        $errors = errors();

        return isset($errors[$field]) ? (string) (is_array($errors[$field]) ? reset($errors[$field]) : $errors[$field]) : null;
    }
}

if (!function_exists('view')) {
    function view(string $template, array $data = []): string
    {
        return View::render($template, $data);
    }
}

if (!function_exists('money')) {
    function money(float|int|string|null $amount, ?string $currency = null): string
    {
        $currency = $currency ?: (string) SettingService::get('billing.currency', 'INR');
        $symbols  = [
            'INR' => '₹', 'USD' => '$', 'EUR' => '€', 'GBP' => '£',
            'AUD' => 'A$', 'CAD' => 'C$', 'AED' => 'AED ', 'SGD' => 'S$',
        ];
        $symbol = $symbols[$currency] ?? ($currency . ' ');

        return $symbol . number_format((float) $amount, 2);
    }
}

if (!function_exists('format_date')) {
    function format_date(?string $date, bool $withTime = false): string
    {
        if ($date === null || $date === '' || str_starts_with($date, '0000')) {
            return '—';
        }
        $ts = strtotime($date);
        if ($ts === false) {
            return '—';
        }

        return date($withTime ? 'd M Y, H:i' : 'd M Y', $ts);
    }
}

if (!function_exists('str_random')) {
    function str_random(int $length = 32): string
    {
        return substr(bin2hex(random_bytes((int) ceil($length / 2))), 0, $length);
    }
}

if (!function_exists('array_get')) {
    function array_get(array $array, string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $array)) {
            return $array[$key];
        }
        $value = $array;
        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }
}

if (!function_exists('billing_cycles')) {
    /**
     * @return array<string,string> cycle key => human label
     */
    function billing_cycles(): array
    {
        return [
            'monthly'      => 'Monthly',
            'quarterly'    => 'Quarterly',
            'semiannually' => 'Semi-Annually',
            'annually'     => 'Annually',
            'biennially'   => 'Biennially',
            'onetime'      => 'One Time',
        ];
    }
}

if (!function_exists('cycle_label')) {
    function cycle_label(?string $cycle): string
    {
        return billing_cycles()[$cycle] ?? ucfirst((string) $cycle);
    }
}

if (!function_exists('cycle_months')) {
    function cycle_months(string $cycle): int
    {
        return [
            'monthly'      => 1,
            'quarterly'    => 3,
            'semiannually' => 6,
            'annually'     => 12,
            'biennially'   => 24,
            'onetime'      => 0,
        ][$cycle] ?? 1;
    }
}

if (!function_exists('status_badge')) {
    /**
     * Maps a domain status to a CSS badge class. Presentation only.
     */
    function status_badge(?string $status): string
    {
        $status = strtolower((string) $status);
        $map    = [
            'active'         => 'success',
            'completed'      => 'success',
            'paid'           => 'success',
            'closed'         => 'muted',
            'open'           => 'info',
            'pending'        => 'warning',
            'processing'     => 'info',
            'provisioning'   => 'info',
            'queued'         => 'info',
            'retrying'       => 'warning',
            'awaiting_payment' => 'warning',
            'partially_paid' => 'warning',
            'unpaid'         => 'warning',
            'draft'          => 'muted',
            'overdue'        => 'danger',
            'suspended'      => 'danger',
            'failed'         => 'danger',
            'terminated'     => 'danger',
            'cancelled'      => 'muted',
            'refunded'       => 'muted',
            'fraud_review'   => 'danger',
            'inactive'       => 'muted',
        ];

        return $map[$status] ?? 'muted';
    }
}

if (!function_exists('human_status')) {
    function human_status(?string $status): string
    {
        return ucwords(str_replace('_', ' ', (string) $status));
    }
}
