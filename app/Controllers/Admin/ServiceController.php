<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Response;
use App\Repositories\ProductRepository;
use App\Repositories\ProvisioningRepository;
use App\Repositories\ServerRepository;
use App\Repositories\ServiceRepository;
use App\Services\ServiceManager;

final class ServiceController extends Controller
{
    public function index(): Response
    {
        $params   = $this->listParams();
        $services = new ServiceRepository();
        $serverId = (int) $this->request->query('server_id', 0);
        $productId = (int) $this->request->query('product_id', 0);

        $paginator = $services->paginateAdmin(
            $params['page'],
            $params['perPage'],
            $params['search'],
            $params['status'],
            '/admin/services',
            [
                'q'          => $params['search'],
                'status'     => $params['status'],
                'server_id'  => $serverId > 0 ? $serverId : '',
                'product_id' => $productId > 0 ? $productId : '',
            ],
            $serverId,
            $productId
        );

        return $this->view('admin/services/index', [
            'layout'    => 'admin',
            'metaTitle' => 'Services',
            'paginator' => $paginator,
            'search'    => $params['search'],
            'status'    => $params['status'],
            'stats'     => $services->stats(),
            'servers'   => (new ServerRepository())->selectList(),
            'products'  => (new ProductRepository())->selectList(),
            'serverId'  => $serverId,
            'productId' => $productId,
        ]);
    }

    public function show(): Response
    {
        $id       = $this->request->routeInt('id');
        $services = new ServiceRepository();
        $service  = $services->findDetailed($id);

        if ($service === null) {
            $this->notFound('That service could not be found.');
        }

        $password = '';
        if (Auth::can('services.manage')) {
            $reveal = (new ServiceManager())->revealPassword($id, (int) (Auth::id() ?? 0), true);
            // Shown behind a click in the UI; the reveal itself is audit logged.
            $password = $reveal['success'] ? $reveal['password'] : '';
        }

        return $this->view('admin/services/show', [
            'layout'      => 'admin',
            'metaTitle'   => (string) $service['domain'],
            'service'     => $service,
            'logs'        => $services->logs($id, 40),
            'invoices'    => $services->invoicesFor($id, 15),
            'jobs'        => (new ProvisioningRepository())->forService($id, 10),
            'servers'     => (new ServerRepository())->selectList(),
            'cycles'      => billing_cycles(),
            'panelPassword' => $password,
            'canManage'   => Auth::can('services.manage'),
        ]);
    }

    public function update(): Response
    {
        $id = $this->request->routeInt('id');

        $data = $this->validate([
            'domain'        => 'max:190',
            'next_due_date' => 'date',
            'expiry_date'   => 'date',
            'billing_cycle' => 'max:20',
            'amount'        => 'decimal',
            'admin_notes'   => 'max:5000',
        ]);

        $result = (new ServiceManager())->updateDetails($id, [
            'domain'        => (string) ($data['domain'] ?? ''),
            'next_due_date' => (string) ($data['next_due_date'] ?? ''),
            'expiry_date'   => (string) ($data['expiry_date'] ?? ''),
            'billing_cycle' => (string) ($data['billing_cycle'] ?? ''),
            'amount'        => (float) ($data['amount'] ?? 0),
            'auto_renew'    => $this->request->bool('auto_renew'),
            'admin_notes'   => (string) ($data['admin_notes'] ?? ''),
        ]);

        return $this->respond($result, $id);
    }

    public function suspend(): Response
    {
        $id     = $this->request->routeInt('id');
        $reason = substr(trim((string) $this->request->post('reason', '')), 0, 255);

        return $this->respond((new ServiceManager())->suspend($id, $reason), $id);
    }

    public function unsuspend(): Response
    {
        $id = $this->request->routeInt('id');

        return $this->respond((new ServiceManager())->unsuspend($id), $id);
    }

    /**
     * Destructive: requires the operator to retype the domain.
     */
    public function terminate(): Response
    {
        $id           = $this->request->routeInt('id');
        $confirmation = (string) $this->request->post('confirm_domain', '');
        $reason       = substr(trim((string) $this->request->post('reason', '')), 0, 255);

        return $this->respond((new ServiceManager())->terminate($id, $confirmation, $reason), $id);
    }

    public function retry(): Response
    {
        $id = $this->request->routeInt('id');

        return $this->respond((new ServiceManager())->retryProvisioning($id), $id);
    }

    public function sync(): Response
    {
        $id = $this->request->routeInt('id');

        return $this->respond((new ServiceManager())->sync($id), $id);
    }

    public function changePackage(): Response
    {
        $id      = $this->request->routeInt('id');
        $package = (string) $this->request->post('package', '');

        return $this->respond((new ServiceManager())->changePackage($id, $package), $id);
    }

    public function changeServer(): Response
    {
        $id       = $this->request->routeInt('id');
        $serverId = (int) $this->request->post('server_id', 0);

        return $this->respond((new ServiceManager())->changeServer($id, $serverId), $id);
    }

    public function resetPassword(): Response
    {
        $id = $this->request->routeInt('id');

        return $this->respond((new ServiceManager())->resetPanelPassword($id), $id);
    }

    /**
     * @param array{success:bool,message:string} $result
     */
    private function respond(array $result, int $id): Response
    {
        if ($this->request->isAjax()) {
            return $this->json($result, $result['success'] ? 200 : 422);
        }

        return $result['success']
            ? $this->success($result['message'], '/admin/services/' . $id)
            : $this->error($result['message'], '/admin/services/' . $id);
    }
}
