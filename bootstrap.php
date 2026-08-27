<?php

declare(strict_types=1);

/**
 * Shared bootstrap for the web front controller and the cron workers.
 *
 * Defines BASE_PATH, loads the Composer autoloader, loads configuration and
 * registers error handlers. Nothing here emits output.
 */

if (!defined('BASE_PATH')) {
    define('BASE_PATH', __DIR__);
}

if (PHP_VERSION_ID < 80200) {
    http_response_code(500);
    exit('PHP 8.2 or newer is required to run this application.');
}

$autoload = BASE_PATH . '/vendor/autoload.php';
if (!is_file($autoload)) {
    http_response_code(500);
    exit('Dependencies are missing. Upload the vendor/ directory or run "composer install".');
}
require $autoload;

use App\Core\Config;
use App\Core\Kernel;

date_default_timezone_set('UTC');

Config::load(BASE_PATH . '/config/config.php');

// Runtime defaults that the installer does not write.
if (Config::get('app.url') === null) {
    Config::set('app.url', '');
}

Kernel::registerErrorHandlers();

return true;
