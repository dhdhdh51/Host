<?php

declare(strict_types=1);

/**
 * Billing worker: renewal invoices, reminders and overdue flags.
 *
 * Every step is idempotent, so running it twice in a day cannot double-invoice
 * or send a reminder twice. All timings come from Settings -> Automation.
 *
 * Cron: 15 2 * * *  php /path/to/cron/billing.php
 */

$triggeredBy = require __DIR__ . '/_bootstrap.php';

use App\Services\BillingService;
use App\Services\CronRunner;

$exitCode = CronRunner::run('billing', static function (CronRunner $run): void {
    $billing = new BillingService();

    $run->absorb($billing->generateRenewalInvoices(), 'Renewals');
    $run->absorb($billing->sendReminders(), 'Reminders');
    $run->absorb($billing->flagOverdue(), 'Overdue');

    $closed = $billing->closeExpiredServices();
    if ($closed > 0) {
        $run->note(sprintf('%d service(s) closed at the end of their term (auto renewal off).', $closed));
    }
}, 45, $triggeredBy);

// Exit only on the command line: the HTTP cron trigger includes this file and
// needs control back to render its JSON response.
if (PHP_SAPI === 'cli') {
    exit($exitCode);
}

return $exitCode;
