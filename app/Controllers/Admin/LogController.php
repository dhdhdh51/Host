<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Response;
use App\Repositories\LogRepository;
use App\Repositories\PaymentRepository;

/**
 * Read-only log viewers. Logs are never editable from the UI: an audit trail
 * that can be rewritten is not an audit trail.
 */
final class LogController extends Controller
{
    public function activity(): Response
    {
        $params = $this->listParams(30);
        $module = substr(trim((string) $this->request->query('module', '')), 0, 60);
        $logs   = new LogRepository();

        return $this->view('admin/logs/activity', [
            'layout'    => 'admin',
            'metaTitle' => 'Audit log',
            'paginator' => $logs->paginateActivity(
                $params['page'],
                $params['perPage'],
                $params['search'],
                $module,
                '/admin/logs',
                ['q' => $params['search'], 'module' => $module]
            ),
            'search'    => $params['search'],
            'module'    => $module,
            'modules'   => $logs->activityModules(),
        ]);
    }

    public function api(): Response
    {
        $params = $this->listParams(30);
        $result = substr(trim((string) $this->request->query('result', '')), 0, 10);

        return $this->view('admin/logs/api', [
            'layout'    => 'admin',
            'metaTitle' => 'API logs',
            'paginator' => (new LogRepository())->paginateApi(
                $params['page'],
                $params['perPage'],
                $params['search'],
                $result,
                '/admin/logs/api',
                ['q' => $params['search'], 'result' => $result]
            ),
            'search'    => $params['search'],
            'result'    => $result,
        ]);
    }

    public function apiDetail(): Response
    {
        $id  = $this->request->routeInt('id');
        $log = (new LogRepository())->findApiLog($id);

        if ($log === null) {
            $this->notFound('That log entry could not be found.');
        }

        return $this->view('admin/logs/api-detail', [
            'layout'    => 'admin',
            'metaTitle' => 'API call #' . $id,
            'log'       => $log,
            'request'   => $this->pretty((string) ($log['request_summary'] ?? '')),
            'response'  => $this->pretty((string) ($log['response_summary'] ?? '')),
        ]);
    }

    public function webhooks(): Response
    {
        $params  = $this->listParams(30);
        $gateway = substr(trim((string) $this->request->query('gateway', '')), 0, 40);

        return $this->view('admin/logs/webhooks', [
            'layout'    => 'admin',
            'metaTitle' => 'Webhook logs',
            'paginator' => (new LogRepository())->paginateWebhooks(
                $params['page'],
                $params['perPage'],
                $gateway,
                '/admin/logs/webhooks',
                ['gateway' => $gateway]
            ),
            'gateway'   => $gateway,
            'gateways'  => (new PaymentRepository())->distinctGateways(),
        ]);
    }

    public function webhookDetail(): Response
    {
        $id  = $this->request->routeInt('id');
        $log = (new LogRepository())->findWebhookLog($id);

        if ($log === null) {
            $this->notFound('That log entry could not be found.');
        }

        return $this->view('admin/logs/webhook-detail', [
            'layout'    => 'admin',
            'metaTitle' => 'Webhook #' . $id,
            'log'       => $log,
            'payload'   => $this->pretty((string) ($log['payload'] ?? '')),
        ]);
    }

    public function cron(): Response
    {
        $params = $this->listParams(30);
        $job    = substr(trim((string) $this->request->query('job', '')), 0, 60);
        $logs   = new LogRepository();

        return $this->view('admin/logs/cron', [
            'layout'    => 'admin',
            'metaTitle' => 'Cron history',
            'paginator' => $logs->paginateCron(
                $params['page'],
                $params['perPage'],
                $job,
                '/admin/logs/cron',
                ['job' => $job]
            ),
            'job'       => $job,
            'jobs'      => $logs->cronJobs(),
            'latest'    => $logs->lastCronRuns(),
        ]);
    }

    private function pretty(string $json): string
    {
        if (trim($json) === '') {
            return '';
        }
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return $json;
        }

        return (string) json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }
}
