<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Response;
use App\Repositories\InvoiceRepository;
use App\Repositories\LogRepository;
use App\Repositories\OrderRepository;
use App\Repositories\PaymentRepository;
use App\Repositories\ServiceRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLogger;
use App\Services\MailService;

final class CustomerController extends Controller
{
    public function index(): Response
    {
        $params = $this->listParams();
        $users  = new UserRepository();

        $paginator = $users->paginateCustomers(
            $params['page'],
            $params['perPage'],
            $params['search'],
            $params['status'],
            '/admin/customers',
            ['q' => $params['search'], 'status' => $params['status']]
        );

        return $this->view('admin/customers/index', [
            'layout'    => 'admin',
            'metaTitle' => 'Customers',
            'paginator' => $paginator,
            'search'    => $params['search'],
            'status'    => $params['status'],
            'stats'     => $users->stats(),
        ]);
    }

    public function create(): Response
    {
        return $this->view('admin/customers/create', [
            'layout'    => 'admin',
            'metaTitle' => 'Add customer',
        ]);
    }

    public function store(): Response
    {
        $data = $this->validate([
            'first_name' => 'required|max:60',
            'last_name'  => 'required|max:60',
            'email'      => 'required|email|max:190|unique:users,email',
            'phone'      => 'phone',
            'company'    => 'max:150',
            'password'   => 'required|password',
            'address1'   => 'max:190',
            'city'       => 'max:90',
            'state'      => 'max:90',
            'country'    => 'max:2',
            'postcode'   => 'max:20',
        ]);

        $users  = new UserRepository();
        $userId = $users->create([
            'type'              => 'customer',
            'first_name'        => (string) $data['first_name'],
            'last_name'         => (string) $data['last_name'],
            'email'             => strtolower((string) $data['email']),
            'phone'             => ($data['phone'] ?? '') !== '' ? (string) $data['phone'] : null,
            'company'           => ($data['company'] ?? '') !== '' ? (string) $data['company'] : null,
            'password'          => Auth::hashPassword((string) $data['password']),
            'status'            => 'active',
            // Created by staff, so treated as verified.
            'email_verified_at' => gmdate('Y-m-d H:i:s'),
        ]);

        $users->upsertProfile($userId, [
            'address1' => ($data['address1'] ?? '') !== '' ? (string) $data['address1'] : null,
            'city'     => ($data['city'] ?? '') !== '' ? (string) $data['city'] : null,
            'state'    => ($data['state'] ?? '') !== '' ? (string) $data['state'] : null,
            'country'  => ($data['country'] ?? '') !== '' ? strtoupper((string) $data['country']) : null,
            'postcode' => ($data['postcode'] ?? '') !== '' ? (string) $data['postcode'] : null,
        ]);

        AuditLogger::log(
            'customer.created',
            'customers',
            'Customer created by staff: ' . (string) $data['email'],
            'user',
            $userId
        );

        if ($this->request->bool('send_welcome')) {
            (new MailService())->sendToCustomer('welcome', $userId, [], 3);
        }

        return $this->success('Customer created.', '/admin/customers/' . $userId);
    }

    public function show(): Response
    {
        $id       = $this->request->routeInt('id');
        $users    = new UserRepository();
        $customer = $users->findCustomerWithProfile($id);

        if ($customer === null) {
            $this->notFound('That customer could not be found.');
        }

        return $this->view('admin/customers/show', [
            'layout'    => 'admin',
            'metaTitle' => trim(((string) $customer['first_name']) . ' ' . ((string) $customer['last_name'])),
            'customer'  => $customer,
            'services'  => (new ServiceRepository())->paginateForUser($id, 1, 25, '', '/admin/customers/' . $id),
            'invoices'  => (new InvoiceRepository())->recentForUser($id, 10),
            'orders'    => (new OrderRepository())->recentForUser($id, 10),
            'payments'  => (new PaymentRepository())->recentForUser($id, 10),
            'tickets'   => (new TicketRepository())->recentForUser($id, 10),
            'activity'  => Auth::can('logs.view')
                ? (new LogRepository())->paginateActivity(1, 15, '', '', '/admin/customers/' . $id)->items
                : [],
            'canEdit'   => Auth::can('customers.edit'),
        ]);
    }

    public function update(): Response
    {
        $id    = $this->request->routeInt('id');
        $users = new UserRepository();

        if ($users->findCustomerWithProfile($id) === null) {
            $this->notFound('That customer could not be found.');
        }

        $data = $this->validate([
            'first_name'  => 'required|max:60',
            'last_name'   => 'required|max:60',
            'email'       => 'required|email|max:190|unique:users,email,' . $id,
            'phone'       => 'phone',
            'company'     => 'max:150',
            'address1'    => 'max:190',
            'address2'    => 'max:190',
            'city'        => 'max:90',
            'state'       => 'max:90',
            'country'     => 'max:2',
            'postcode'    => 'max:20',
            'tax_id'      => 'max:60',
            'admin_notes' => 'max:5000',
        ]);

        $users->update($id, [
            'first_name' => (string) $data['first_name'],
            'last_name'  => (string) $data['last_name'],
            'email'      => strtolower((string) $data['email']),
            'phone'      => ($data['phone'] ?? '') !== '' ? (string) $data['phone'] : null,
            'company'    => ($data['company'] ?? '') !== '' ? (string) $data['company'] : null,
        ]);

        $users->upsertProfile($id, [
            'address1'    => ($data['address1'] ?? '') !== '' ? (string) $data['address1'] : null,
            'address2'    => ($data['address2'] ?? '') !== '' ? (string) $data['address2'] : null,
            'city'        => ($data['city'] ?? '') !== '' ? (string) $data['city'] : null,
            'state'       => ($data['state'] ?? '') !== '' ? (string) $data['state'] : null,
            'country'     => ($data['country'] ?? '') !== '' ? strtoupper((string) $data['country']) : null,
            'postcode'    => ($data['postcode'] ?? '') !== '' ? (string) $data['postcode'] : null,
            'tax_id'      => ($data['tax_id'] ?? '') !== '' ? (string) $data['tax_id'] : null,
            'admin_notes' => ($data['admin_notes'] ?? '') !== '' ? (string) $data['admin_notes'] : null,
        ]);

        AuditLogger::log('customer.updated', 'customers', 'Customer profile updated', 'user', $id);

        return $this->success('Customer updated.', '/admin/customers/' . $id);
    }

    public function setStatus(): Response
    {
        $id     = $this->request->routeInt('id');
        $status = (string) $this->request->post('status', '');

        if (!in_array($status, ['active', 'pending', 'inactive', 'suspended', 'closed'], true)) {
            return $this->error('Unknown status.', '/admin/customers/' . $id);
        }

        $users    = new UserRepository();
        $customer = $users->findCustomerWithProfile($id);
        if ($customer === null) {
            $this->notFound('That customer could not be found.');
        }

        $users->update($id, ['status' => $status]);

        AuditLogger::log(
            'customer.status',
            'customers',
            sprintf('Customer %s set to %s', (string) $customer['email'], $status),
            'user',
            $id
        );

        // Suspending the account does not touch hosting: that is a separate,
        // explicit action so billing and hosting never diverge by accident.
        $note = $status === 'suspended'
            ? ' Their hosting services are unchanged - suspend those individually if needed.'
            : '';

        return $this->success('Customer status set to ' . $status . '.' . $note, '/admin/customers/' . $id);
    }

    public function resetPassword(): Response
    {
        $id       = $this->request->routeInt('id');
        $users    = new UserRepository();
        $customer = $users->findCustomerWithProfile($id);

        if ($customer === null) {
            $this->notFound('That customer could not be found.');
        }

        $data = $this->validate(['password' => 'required|password']);

        $users->updatePassword($id, Auth::hashPassword((string) $data['password']));

        AuditLogger::log(
            'customer.password_reset',
            'customers',
            'Password reset by staff for ' . (string) $customer['email'],
            'user',
            $id
        );

        return $this->success(
            'Password updated. Share it with the customer over a secure channel and ask them to change it.',
            '/admin/customers/' . $id
        );
    }
}
