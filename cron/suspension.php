<?php

declare(strict_types=1);

/**
 * Suspension worker.
 *
 * Queues suspension for services whose invoice is overdue beyond the configured
 * grace period. It only ever *queues* the action - the provisioning worker talks
 * to CyberPanel, so a panel outage delays suspension instead of losing it.
 *
 * Cron: 30 2 * * *  php /path/to/cron/suspension.php
 */

$triggeredBy = require __DIR__ . '/_bootstrap.php';

use App\Services\BillingService;
use App\Services\CronRunner;

$exitCode = CronRunner::run('suspension', static function (CronRunner $run): void {
    $run->absorb((new BillingService())->suspendOverdue(), 'Suspension');
}, 30, $triggeredBy);

// Exit only on the command line: the HTTP cron trigger includes this file and
// needs control back to render its JSON response.
if (PHP_SAPI === 'cli') {
    exit($exitCode);
}

return $exitCode;
