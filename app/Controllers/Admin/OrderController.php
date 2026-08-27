<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Response;
use App\Repositories\LogRepository;
use App\Repositories\OrderRepository;
use App\Services\AuditLogger;
use App\Services\OrderService;
use App\Services\ProvisioningService;

final class OrderController extends Controller
{
    public function index(): Response
    {
        $params = $this->listParams();
        $orders = new OrderRepository();

        $paginator = $orders->paginateAdmin(
            $params['page'],
            $params['perPage'],
            $params['search'],
            $params['status'],
            '/admin/orders',
            ['q' => $params['search'], 'status' => $params['status']]
        );

        return $this->view('admin/orders/index', [
            'layout'    => 'admin',
            'metaTitle' => 'Orders',
            'paginator' => $paginator,
            'search'    => $params['search'],
            'status'    => $params['status'],
            'stats'     => $orders->stats(),
            'statuses'  => $this->statuses(),
        ]);
    }

    public function show(): Response
    {
        $id     = $this->request->routeInt('id');
        $orders = new OrderRepository();
        $order  = $orders->findWithCustomer($id);

        if ($order === null) {
            $this->notFound('That order could not be found.');
        }

        return $this->view('admin/orders/show', [
            'layout'    => 'admin',
            'metaTitle' => 'Order ' . (string) $order['order_number'],
            'order'     => $order,
            'items'     => $orders->items($id),
            'invoice'   => $orders->invoiceFor($id),
            'statuses'  => $this->statuses(),
            'activity'  => (new LogRepository())->paginateActivity(1, 20, '', '', '')->items,
        ]);
    }

    public function setStatus(): Response
    {
        $id     = $this->request->routeInt('id');
        $status = (string) $this->request->post('status', '');
        $orders = new OrderRepository();
        $order  = $orders->find($id);

        if ($order === null) {
            $this->notFound('That order could not be found.');
        }
        if (!array_key_exists($status, $this->statuses())) {
            return $this->error('Unknown order status.', '/admin/orders/' . $id);
        }

        // Marking an order "paid" by hand would fake money: payments must be
        // recorded against the invoice so the ledger stays truthful.
        if ($status === 'paid') {
            return $this->error(
                'To mark an order paid, record the payment on its invoice. That keeps payments, invoices and provisioning consistent.',
                '/admin/orders/' . $id
            );
        }

        $orders->setStatus($id, $status);

        AuditLogger::log(
            'order.status',
            'orders',
            sprintf('Order %s status set to %s', (string) $order['order_number'], $status),
            'order',
            $id
        );

        return $this->success('Order status updated to ' . human_status($status) . '.', '/admin/orders/' . $id);
    }

    public function cancel(): Response
    {
        $id     = $this->request->routeInt('id');
        $reason = substr(trim((string) $this->request->post('reason', '')), 0, 255);

        if ($reason === '') {
            return $this->error('Give a reason for cancelling this order.', '/admin/orders/' . $id);
        }

        if (!(new OrderService())->cancel($id, $reason, \App\Core\Auth::id())) {
            return $this->error(
                'This order cannot be cancelled because it is already paid or active. Refund the payment or terminate the service instead.',
                '/admin/orders/' . $id
            );
        }

        return $this->success('Order cancelled and its unpaid invoice voided.', '/admin/orders/' . $id);
    }

    /**
     * Manual provisioning trigger for a paid order.
     */
    public function provision(): Response
    {
        $id     = $this->request->routeInt('id');
        $orders = new OrderRepository();
        $order  = $orders->find($id);

        if ($order === null) {
            $this->notFound('That order could not be found.');
        }

        $invoice = $orders->invoiceFor($id);
        if ($invoice === null || (string) $invoice['status'] !== 'paid') {
            return $this->error(
                'Provisioning is only started for a paid order. Record the payment on its invoice first.',
                '/admin/orders/' . $id
            );
        }

        $jobIds = (new ProvisioningService())->enqueueForOrder($id);

        if ($jobIds === []) {
            return $this->error(
                'Nothing to provision: either every service is already set up, or automatic provisioning is disabled in settings.',
                '/admin/orders/' . $id
            );
        }

        AuditLogger::log(
            'order.provision',
            'provisioning',
            sprintf('Provisioning queued manually for order %s (%d job(s))', (string) $order['order_number'], count($jobIds)),
            'order',
            $id
        );

        return $this->success(
            sprintf('%d provisioning job(s) queued. They run on the next worker cycle.', count($jobIds)),
            '/admin/provisioning'
        );
    }

    public function saveNotes(): Response
    {
        $id     = $this->request->routeInt('id');
        $orders = new OrderRepository();

        if ($orders->find($id) === null) {
            $this->notFound('That order could not be found.');
        }

        $notes = substr(trim((string) $this->request->post('admin_notes', '')), 0, 5000);
        $orders->update($id, ['admin_notes' => $notes !== '' ? $notes : null]);

        AuditLogger::log('order.notes', 'orders', 'Internal notes updated', 'order', $id);

        return $this->success('Notes saved.', '/admin/orders/' . $id);
    }

    /**
     * @return array<string,string>
     */
    private function statuses(): array
    {
        return [
            'pending'          => 'Pending',
            'awaiting_payment' => 'Awaiting payment',
            'paid'             => 'Paid',
            'processing'       => 'Processing',
            'active'           => 'Active',
            'fraud_review'     => 'Fraud review',
            'cancelled'        => 'Cancelled',
            'failed'           => 'Failed',
            'refunded'         => 'Refunded',
        ];
    }
}
