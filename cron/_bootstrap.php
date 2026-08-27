<?php

declare(strict_types=1);

/**
 * Shared bootstrap for every cron worker.
 *
 * Included by cron/*.php. Loads the application, refuses to run when the app is
 * not installed, and exposes $triggeredBy so cron_logs records how the job was
 * started (cli or http).
 */

if (!defined('BASE_PATH')) {
    require dirname(__DIR__) . '/bootstrap.php';
}

if (!App\Core\Config::loaded()) {
    fwrite(STDERR, "HostFlow is not configured yet. Run the installer at /install/ first.\n");
    exit(1);
}

// Cron work is not a web request: no session, no output buffering limits.
@set_time_limit(0);
@ini_set('memory_limit', '256M');

/** @var string $triggeredBy */
$triggeredBy = isset($GLOBALS['HOSTFLOW_CRON_TRIGGER']) ? (string) $GLOBALS['HOSTFLOW_CRON_TRIGGER'] : 'cli';

return $triggeredBy;
