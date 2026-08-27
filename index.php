<?php

declare(strict_types=1);

/**
 * Front controller. Every web request enters here (see .htaccess).
 */

require __DIR__ . '/bootstrap.php';

use App\Core\Kernel;
use App\Core\Request;
use App\Core\Router;

$router = new Router();
require __DIR__ . '/routes.php';

$request  = new Request();
$kernel   = new Kernel($router);
$response = $kernel->handle($request);
$response->send();
