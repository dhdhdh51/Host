<?php

declare(strict_types=1);

namespace App\Controllers\Webhook;

use App\Core\Config;
use App\Core\Controller;
use App\Core\Logger;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;

/**
 * HTTP fallback for hosts without shell cron.
 *
 *   GET /cron/run?job=billing&key=<cron.http_key>
 *
 * Disabled unless `cron.http_key` is set in config/config.php. The key is
 * compared in constant time and attempts are rate limited, because this endpoint
 * can trigger billing.
 */
final class CronController extends Controller
{
    /** @var list<string> */
    private const JOBS = [
        'billing', 'provisioning', 'suspension', 'termination', 'email_queue', 'notifications', 'cleanup',
    ];

    public function run(): Response
    {
        $configuredKey = (string) Config::get('cron.http_key', '');
        if ($configuredKey === '') {
            return Response::json([
                'success' => false,
                'message' => 'HTTP cron triggering is disabled. Set cron.http_key in config/config.php to enable it.',
            ], 404);
        }

        $ip = Request::clientIp();
        if (!RateLimiter::attempt('cron-http:' . $ip, 60, 3600)) {
            return Response::json(['success' => false, 'message' => 'Too many requests.'], 429);
        }

        $providedKey = (string) $this->request->query('key', '');
        if ($providedKey === '' || !hash_equals($configuredKey, $providedKey)) {
            Logger::warning('Rejected HTTP cron trigger with a bad key', ['ip' => $ip]);
            // 404 rather than 403 so the endpoint is not advertised.
            return Response::json(['success' => false, 'message' => 'Not found.'], 404);
        }

        $job = strtolower(trim((string) $this->request->query('job', '')));
        if (!in_array($job, self::JOBS, true)) {
            return Response::json([
                'success' => false,
                'message' => 'Unknown job. Available: ' . implode(', ', self::JOBS),
            ], 400);
        }

        $script = BASE_PATH . '/cron/' . $job . '.php';
        if (!is_file($script)) {
            return Response::json(['success' => false, 'message' => 'Job script is missing.'], 500);
        }

        // Long jobs must not be cut short by the web server's default limit.
        @set_time_limit(600);
        ignore_user_abort(true);

        $GLOBALS['HOSTFLOW_CRON_TRIGGER'] = 'http';

        ob_start();
        try {
            require $script;
        } catch (\Throwable $e) {
            ob_end_clean();
            Logger::critical('HTTP cron run failed', ['job' => $job, 'error' => $e->getMessage()]);

            return Response::json(['success' => false, 'job' => $job, 'message' => 'The job failed. Check storage/logs.'], 500);
        }
        $output = (string) ob_get_clean();

        return Response::json([
            'success' => true,
            'job'     => $job,
            'output'  => array_values(array_filter(explode("\n", trim($output)))),
        ]);
    }
}
