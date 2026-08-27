<?php

declare(strict_types=1);

/**
 * Termination worker.
 *
 * Queues termination for long-overdue suspended services. Disabled by default
 * (automation.auto_terminate = 0) because termination destroys customer data -
 * enable it deliberately once your retention policy is written down.
 *
 * Cron: 45 2 * * *  php /path/to/cron/termination.php
 */

$triggeredBy = require __DIR__ . '/_bootstrap.php';

use App\Services\BillingService;
use App\Services\CronRunner;

$exitCode = CronRunner::run('termination', static function (CronRunner $run): void {
    $run->absorb((new BillingService())->terminateOverdue(), 'Termination');
}, 30, $triggeredBy);

// Exit only on the command line: the HTTP cron trigger includes this file and
// needs control back to render its JSON response.
if (PHP_SAPI === 'cli') {
    exit($exitCode);
}

return $exitCode;
