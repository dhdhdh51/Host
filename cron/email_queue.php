<?php

declare(strict_types=1);

/**
 * Email delivery worker.
 *
 * Sends queued messages through PHPMailer with bounded retries. Queueing (rather
 * than sending inline) is what keeps checkout and webhook handling fast when an
 * SMTP server is slow or unreachable.
 *
 * Cron: * / 5 * * * *  php /path/to/cron/email_queue.php
 */

$triggeredBy = require __DIR__ . '/_bootstrap.php';

use App\Services\CronRunner;
use App\Services\MailService;
use App\Services\SettingService;

$exitCode = CronRunner::run('email_queue', static function (CronRunner $run): void {
    $batch = max(1, (int) SettingService::get('automation.email_batch_size', 25));
    $stats = (new MailService())->processQueue($batch);

    $run->count($stats['sent'], $stats['failed']);

    if ($stats['processed'] === 0) {
        $run->note('The mail queue is empty.');

        return;
    }

    $run->note(sprintf('%d sent, %d failed out of %d claimed.', $stats['sent'], $stats['failed'], $stats['processed']));
}, 15, $triggeredBy);

// Exit only on the command line: the HTTP cron trigger includes this file and
// needs control back to render its JSON response.
if (PHP_SAPI === 'cli') {
    exit($exitCode);
}

return $exitCode;
