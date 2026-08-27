<?php

declare(strict_types=1);

/**
 * Notification worker: expiry warnings, domain expiry and ticket housekeeping.
 *
 * Cron: 0 3 * * *  php /path/to/cron/notifications.php
 */

$triggeredBy = require __DIR__ . '/_bootstrap.php';

use App\Repositories\DomainRepository;
use App\Services\BillingService;
use App\Services\CronRunner;
use App\Services\TicketService;

$exitCode = CronRunner::run('notifications', static function (CronRunner $run): void {
    $run->absorb((new BillingService())->sendExpiryNotices(), 'Expiry notices');

    $expired = (new DomainRepository())->markExpired();
    if ($expired > 0) {
        $run->note(sprintf('%d domain(s) marked expired.', $expired));
    }

    $closed = (new TicketService())->autoCloseStale();
    if ($closed > 0) {
        $run->note(sprintf('%d answered ticket(s) auto-closed after the configured wait.', $closed));
    }
}, 30, $triggeredBy);

// Exit only on the command line: the HTTP cron trigger includes this file and
// needs control back to render its JSON response.
if (PHP_SAPI === 'cli') {
    exit($exitCode);
}

return $exitCode;
