<?php

declare(strict_types=1);

/**
 * Housekeeping worker: log retention, expired tokens, sent mail and old backups.
 *
 * Keeps the database small on shared hosting while preserving the audit trail
 * far longer than the noisy API/webhook logs.
 *
 * Cron: 30 3 * * *  php /path/to/cron/cleanup.php
 */

$triggeredBy = require __DIR__ . '/_bootstrap.php';

use App\Repositories\EmailTemplateRepository;
use App\Repositories\LogRepository;
use App\Repositories\NotificationRepository;
use App\Services\BackupService;
use App\Services\CronRunner;
use App\Services\SettingService;

$exitCode = CronRunner::run('cleanup', static function (CronRunner $run): void {
    $retention = max(7, (int) SettingService::get('automation.log_retention_days', 120));

    // Audit logs are kept roughly three times longer than API chatter.
    $removed = (new LogRepository())->purge($retention, $retention, $retention * 3, $retention);
    foreach ($removed as $table => $count) {
        if ($count > 0) {
            $run->note(sprintf('%s: removed %d row(s).', $table, $count));
            $run->count($count);
        }
    }

    $sent = (new EmailTemplateRepository())->purgeSent(30);
    if ($sent > 0) {
        $run->note(sprintf('email_queue: removed %d delivered message(s).', $sent));
    }

    $notifications = (new NotificationRepository())->purgeOlderThan(180);
    if ($notifications > 0) {
        $run->note(sprintf('notifications: removed %d read notification(s).', $notifications));
    }

    $backups = (new BackupService())->pruneOlderThan(30);
    if ($backups > 0) {
        $run->note(sprintf('backups: pruned %d file(s) older than 30 days.', $backups));
    }

    // Clear expired provisioning locks left by a killed worker.
    App\Core\Database::instance()->query('DELETE FROM cron_locks WHERE expires_at < UTC_TIMESTAMP()');
}, 30, $triggeredBy);

// Exit only on the command line: the HTTP cron trigger includes this file and
// needs control back to render its JSON response.
if (PHP_SAPI === 'cli') {
    exit($exitCode);
}

return $exitCode;
