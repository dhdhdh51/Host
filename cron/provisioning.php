<?php

declare(strict_types=1);

/**
 * Provisioning worker.
 *
 * Drains the provisioning queue: creates, suspends, unsuspends, terminates and
 * syncs hosting accounts through the CyberPanel module. Safe to run every few
 * minutes - a database lock stops overlapping runs and each job is claimed
 * atomically, so two workers never touch the same job.
 *
 * Cron: * / 5 * * * *  php /path/to/cron/provisioning.php
 */

$triggeredBy = require __DIR__ . '/_bootstrap.php';

use App\Services\CronRunner;
use App\Services\ProvisioningService;
use App\Services\SettingService;

$exitCode = CronRunner::run('provisioning', static function (CronRunner $run): void {
    if (!(bool) SettingService::get('provisioning.enabled', true)) {
        $run->note('Automatic provisioning is disabled in settings; nothing was processed.');

        return;
    }

    $batch = max(1, (int) SettingService::get('automation.provisioning_batch_size', 10));
    $stats = (new ProvisioningService())->runQueue($batch);

    $run->absorb($stats);

    if ($stats['processed'] === 0) {
        $run->note('No jobs were ready to run.');
    }
}, 30, $triggeredBy);

// Exit only on the command line: the HTTP cron trigger includes this file and
// needs control back to render its JSON response.
if (PHP_SAPI === 'cli') {
    exit($exitCode);
}

return $exitCode;
