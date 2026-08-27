<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Response;
use App\Repositories\ProvisioningRepository;
use App\Services\AuditLogger;
use App\Services\ProvisioningService;
use App\Services\SettingService;

final class ProvisioningController extends Controller
{
    public function index(): Response
    {
        $params = $this->listParams();
        $jobs   = new ProvisioningRepository();

        $paginator = $jobs->paginateAdmin(
            $params['page'],
            $params['perPage'],
            $params['status'],
            '/admin/provisioning',
            ['status' => $params['status']]
        );

        return $this->view('admin/provisioning/index', [
            'layout'    => 'admin',
            'metaTitle' => 'Provisioning queue',
            'paginator' => $paginator,
            'status'    => $params['status'],
            'stats'     => $jobs->stats(),
            'enabled'   => (bool) SettingService::get('provisioning.enabled', true),
        ]);
    }

    public function show(): Response
    {
        $id  = $this->request->routeInt('id');
        $job = (new ProvisioningRepository())->findDetailed($id);

        if ($job === null) {
            $this->notFound('That job could not be found.');
        }

        return $this->view('admin/provisioning/show', [
            'layout'    => 'admin',
            'metaTitle' => 'Job #' . $id,
            'job'       => $job,
            'payload'   => $this->prettyJson((string) ($job['payload'] ?? '')),
            'response'  => $this->prettyJson((string) ($job['response'] ?? '')),
        ]);
    }

    public function retry(): Response
    {
        $id   = $this->request->routeInt('id');
        $jobs = new ProvisioningRepository();

        if ($jobs->find($id) === null) {
            $this->notFound('That job could not be found.');
        }

        if (!$jobs->requeue($id)) {
            return $this->error('Only failed, retrying or cancelled jobs can be requeued.', '/admin/provisioning/' . $id);
        }

        AuditLogger::log('provisioning.requeued', 'provisioning', 'Job #' . $id . ' requeued by staff', 'job', $id);

        return $this->success('Job requeued. It runs on the next worker cycle.', '/admin/provisioning/' . $id);
    }

    public function cancel(): Response
    {
        $id   = $this->request->routeInt('id');
        $jobs = new ProvisioningRepository();

        if ($jobs->find($id) === null) {
            $this->notFound('That job could not be found.');
        }

        if (!$jobs->cancel($id)) {
            return $this->error('A job that is already running or completed cannot be cancelled.', '/admin/provisioning/' . $id);
        }

        AuditLogger::log('provisioning.cancelled', 'provisioning', 'Job #' . $id . ' cancelled by staff', 'job', $id);

        return $this->success('Job cancelled.', '/admin/provisioning/' . $id);
    }

    /**
     * Runs a small batch immediately, for operators who do not want to wait for
     * the next cron tick while debugging.
     */
    public function runNow(): Response
    {
        @set_time_limit(300);

        $stats = (new ProvisioningService())->runQueue(5, 'admin-' . substr(bin2hex(random_bytes(3)), 0, 6));

        AuditLogger::log(
            'provisioning.manual_run',
            'provisioning',
            sprintf(
                'Queue run from the admin panel: %d processed, %d succeeded, %d failed',
                $stats['processed'],
                $stats['succeeded'],
                $stats['failed']
            ),
            'provisioning',
            null
        );

        if ($stats['processed'] === 0) {
            return $this->success('No jobs were ready to run.', '/admin/provisioning');
        }

        $summary = sprintf(
            '%d job(s) processed - %d succeeded, %d failed.',
            $stats['processed'],
            $stats['succeeded'],
            $stats['failed']
        );

        return $stats['failed'] > 0
            ? $this->error($summary . ' ' . implode(' | ', array_slice($stats['messages'], 0, 3)), '/admin/provisioning')
            : $this->success($summary, '/admin/provisioning');
    }

    private function prettyJson(string $json): string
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
