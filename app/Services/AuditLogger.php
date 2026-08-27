<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Request;

/**
 * Writes the audit trail (`activity_logs`).
 *
 * The actor name and role are denormalised so the history remains readable
 * after a staff account is removed. Secrets are never passed in here - the
 * description is a human sentence, not a payload dump.
 */
final class AuditLogger
{
    public static function log(
        string $action,
        string $module,
        string $description,
        ?string $entityType = null,
        ?int $entityId = null,
        ?int $actorId = null
    ): void {
        try {
            $actor = Auth::user();
            $name  = $actor !== null ? trim(((string) $actor['first_name']) . ' ' . ((string) $actor['last_name'])) : 'System';
            $role  = $actor !== null ? (string) ($actor['role_slug'] ?? $actor['type']) : 'system';

            Database::instance()->insert('activity_logs', [
                'user_id'     => $actorId ?? ($actor !== null ? (int) $actor['id'] : null),
                'user_name'   => $name,
                'role'        => $role,
                'ip_address'  => Request::clientIp(),
                'user_agent'  => Request::userAgent(),
                'action'      => substr($action, 0, 80),
                'module'      => substr($module, 0, 60),
                'entity_type' => $entityType === null ? null : substr($entityType, 0, 60),
                'entity_id'   => $entityId,
                'description' => substr($description, 0, 500),
            ]);
        } catch (\Throwable $e) {
            // Audit failures must not break the operation being audited.
            Logger::error('Audit log write failed', ['error' => $e->getMessage(), 'action' => $action]);
        }
    }

    /**
     * Log entry attributed to automation rather than a signed-in user.
     */
    public static function system(
        string $action,
        string $module,
        string $description,
        ?string $entityType = null,
        ?int $entityId = null
    ): void {
        try {
            Database::instance()->insert('activity_logs', [
                'user_id'     => null,
                'user_name'   => 'Automation',
                'role'        => 'system',
                'ip_address'  => PHP_SAPI === 'cli' ? 'cli' : Request::clientIp(),
                'user_agent'  => PHP_SAPI === 'cli' ? 'cron' : Request::userAgent(),
                'action'      => substr($action, 0, 80),
                'module'      => substr($module, 0, 60),
                'entity_type' => $entityType === null ? null : substr($entityType, 0, 60),
                'entity_id'   => $entityId,
                'description' => substr($description, 0, 500),
            ]);
        } catch (\Throwable $e) {
            Logger::error('System audit log write failed', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Service specific timeline shown on the admin service page.
     */
    public static function service(int $serviceId, string $action, string $status, string $message, ?int $actorId = null): void
    {
        try {
            Database::instance()->insert('service_logs', [
                'service_id' => $serviceId,
                'user_id'    => $actorId ?? Auth::id(),
                'action'     => substr($action, 0, 60),
                'status'     => in_array($status, ['success', 'failed', 'info'], true) ? $status : 'info',
                'message'    => substr($message, 0, 500),
            ]);
        } catch (\Throwable $e) {
            Logger::error('Service log write failed', ['error' => $e->getMessage(), 'service_id' => $serviceId]);
        }
    }
}
