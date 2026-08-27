<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;

/**
 * In-dashboard notifications shown in the customer panel bell menu.
 *
 * Each notification type maps to a toggle in Settings -> Notifications so an
 * operator can quieten categories without touching code.
 */
final class NotificationService
{
    public const INVOICE_CREATED    = 'invoice_created';
    public const PAYMENT_RECEIVED   = 'payment_received';
    public const SERVICE_ACTIVATED  = 'service_activated';
    public const SERVICE_SUSPENDED  = 'service_suspended';
    public const SERVICE_EXPIRING   = 'service_expiring';
    public const SERVICE_TERMINATED = 'service_terminated';
    public const TICKET_REPLY       = 'ticket_reply';
    public const ORDER_UPDATE       = 'order_update';
    public const PROVISIONING       = 'provisioning';

    public static function push(
        int $userId,
        string $type,
        string $title,
        string $message = '',
        string $url = '',
        string $icon = ''
    ): bool {
        if (!self::enabled($type)) {
            return false;
        }

        try {
            Database::instance()->insert('notifications', [
                'user_id' => $userId,
                'type'    => substr($type, 0, 60),
                'title'   => substr($title, 0, 190),
                'message' => $message === '' ? null : substr($message, 0, 500),
                'url'     => $url === '' ? null : substr($url, 0, 255),
                'icon'    => $icon === '' ? self::iconFor($type) : substr($icon, 0, 40),
            ]);

            return true;
        } catch (\Throwable $e) {
            Logger::error('Notification insert failed', ['error' => $e->getMessage(), 'type' => $type]);

            return false;
        }
    }

    /**
     * Types that have no explicit toggle default to enabled.
     */
    private static function enabled(string $type): bool
    {
        $key = 'notifications.' . $type;
        if (!SettingService::has($key)) {
            return true;
        }

        return (bool) SettingService::get($key, true);
    }

    private static function iconFor(string $type): string
    {
        return match ($type) {
            self::INVOICE_CREATED    => 'invoice',
            self::PAYMENT_RECEIVED   => 'payment',
            self::SERVICE_ACTIVATED  => 'check',
            self::SERVICE_SUSPENDED  => 'warning',
            self::SERVICE_TERMINATED => 'danger',
            self::SERVICE_EXPIRING   => 'clock',
            self::TICKET_REPLY       => 'ticket',
            self::PROVISIONING       => 'server',
            default                  => 'bell',
        };
    }
}
