<?php

declare(strict_types=1);

namespace App\Controllers\Client;

use App\Core\Controller;
use App\Core\Response;
use App\Repositories\ServiceRepository;
use App\Services\AuditLogger;
use App\Services\ServiceManager;
use Modules\Domain\ManualRegistrar;

final class ServiceController extends Controller
{
    public function index(): Response
    {
        $userId = $this->requireCustomer();
        $params = $this->listParams();

        $services  = new ServiceRepository();
        $paginator = $services->paginateForUser(
            $userId,
            $params['page'],
            $params['perPage'],
            $params['status'],
            '/client/services',
            ['status' => $params['status']]
        );

        return $this->view('client/services', [
            'layout'    => 'client',
            'metaTitle' => 'My services',
            'paginator' => $paginator,
            'status'    => $params['status'],
        ]);
    }

    public function show(): Response
    {
        $userId  = $this->requireCustomer();
        $id      = $this->request->routeInt('id');
        $service = (new ServiceRepository())->findForUser($id, $userId);

        if ($service === null) {
            $this->notFound('That service could not be found.');
        }

        $repo = new ServiceRepository();

        $nameservers = array_values(array_filter([
            (string) ($service['nameserver1'] ?? ''),
            (string) ($service['nameserver2'] ?? ''),
            (string) ($service['nameserver3'] ?? ''),
            (string) ($service['nameserver4'] ?? ''),
        ]));
        if ($nameservers === []) {
            $nameservers = ManualRegistrar::suggestedNameservers(
                $service['server_id'] === null ? null : (int) $service['server_id']
            );
        }

        // Only the customer-safe panel URL is exposed - never API credentials.
        $panelUrl = trim((string) ($service['panel_url'] ?? ''));
        if ($panelUrl === '') {
            $host     = (string) ($service['server_hostname'] ?? $service['server_ip'] ?? '');
            $panelUrl = $host !== '' ? 'https://' . $host . ':8090' : '';
        }

        return $this->view('client/service', [
            'layout'      => 'client',
            'metaTitle'   => (string) $service['domain'],
            'service'     => $service,
            'invoices'    => $repo->invoicesFor($id, 10),
            'logs'        => $this->customerVisibleLogs($repo->logs($id, 30)),
            'nameservers' => $nameservers,
            'panelUrl'    => $panelUrl,
        ]);
    }

    /**
     * Reveals the initial control panel password on demand (JSON).
     *
     * Never sent by email and never printed in the page source: the customer has
     * to ask for it, and the request is written to the audit log.
     */
    public function revealPassword(): Response
    {
        $userId = $this->requireCustomer();
        $id     = $this->request->routeInt('id');

        $result = (new ServiceManager())->revealPassword($id, $userId, false);

        return $this->json($result, $result['success'] ? 200 : 404);
    }

    public function toggleAutoRenew(): Response
    {
        $userId  = $this->requireCustomer();
        $id      = $this->request->routeInt('id');
        $repo    = new ServiceRepository();
        $service = $repo->findForUser($id, $userId);

        if ($service === null) {
            $this->notFound('That service could not be found.');
        }
        if ((string) $service['billing_cycle'] === 'onetime') {
            return $this->error('One-time services do not renew.', '/client/services/' . $id);
        }

        $enable = $this->request->bool('auto_renew');
        $repo->update($id, ['auto_renew' => $enable ? 1 : 0]);

        AuditLogger::log(
            'service.auto_renew',
            'services',
            sprintf('Customer turned auto renewal %s for %s', $enable ? 'on' : 'off', (string) $service['domain']),
            'service',
            $id,
            $userId
        );
        AuditLogger::service($id, 'auto_renew', 'info', 'Customer set auto renewal ' . ($enable ? 'on' : 'off') . '.', $userId);

        return $this->success(
            $enable
                ? 'Auto renewal is on. We will invoice you before each due date.'
                : 'Auto renewal is off. This service will stop at the end of the current term.',
            '/client/services/' . $id
        );
    }

    /**
     * A cancellation request is recorded, not executed: staff review it so a
     * customer can never destroy hosting data with one click.
     */
    public function requestCancellation(): Response
    {
        $userId  = $this->requireCustomer();
        $id      = $this->request->routeInt('id');
        $repo    = new ServiceRepository();
        $service = $repo->findForUser($id, $userId);

        if ($service === null) {
            $this->notFound('That service could not be found.');
        }
        if (in_array((string) $service['status'], ['terminated', 'cancelled'], true)) {
            return $this->error('That service is already closed.', '/client/services/' . $id);
        }

        $reason = substr(trim((string) $this->request->post('reason', '')), 0, 500);
        if ($reason === '') {
            return $this->error('Tell us briefly why you are cancelling so we can help.', '/client/services/' . $id);
        }

        $repo->update($id, ['auto_renew' => 0]);

        AuditLogger::service(
            $id,
            'cancellation.requested',
            'info',
            'Customer requested cancellation: ' . $reason,
            $userId
        );
        AuditLogger::log(
            'service.cancellation_requested',
            'services',
            sprintf('Cancellation requested for %s: %s', (string) $service['domain'], $reason),
            'service',
            $id,
            $userId
        );

        // Raise a ticket so the request lands in the support queue.
        (new \App\Services\TicketService())->create(
            $userId,
            'Cancellation request: ' . (string) $service['domain'],
            "The customer requested cancellation of this service.\n\nReason: " . $reason,
            0,
            'medium',
            $id
        );

        return $this->success(
            'Your cancellation request has been sent to our team and auto renewal is now off. '
            . 'Your service stays online until the end of the current term.',
            '/client/services/' . $id
        );
    }

    /**
     * Filters the internal timeline down to entries that make sense to a
     * customer (no server names, no API detail).
     *
     * @param  list<array<string,mixed>> $logs
     * @return list<array<string,mixed>>
     */
    private function customerVisibleLogs(array $logs): array
    {
        $visible = ['provisioning.completed', 'suspend', 'unsuspend', 'terminate', 'renewed', 'auto_renew',
                    'provisioning.queued', 'password.reset', 'cancellation.requested', 'activated.manual'];

        return array_values(array_filter(
            $logs,
            static fn (array $log): bool => in_array((string) $log['action'], $visible, true)
        ));
    }
}
