<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Response;
use App\Repositories\InvoiceRepository;
use App\Repositories\PaymentRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLogger;
use App\Services\InvoicePdfService;
use App\Services\InvoiceService;
use App\Services\PaymentService;

final class InvoiceController extends Controller
{
    public function index(): Response
    {
        $params   = $this->listParams();
        $invoices = new InvoiceRepository();

        $paginator = $invoices->paginateAdmin(
            $params['page'],
            $params['perPage'],
            $params['search'],
            $params['status'],
            '/admin/invoices',
            ['q' => $params['search'], 'status' => $params['status']]
        );

        return $this->view('admin/invoices/index', [
            'layout'    => 'admin',
            'metaTitle' => 'Invoices',
            'paginator' => $paginator,
            'search'    => $params['search'],
            'status'    => $params['status'],
            'stats'     => $invoices->stats(),
        ]);
    }

    public function show(): Response
    {
        $id       = $this->request->routeInt('id');
        $invoices = new InvoiceRepository();
        $invoice  = $invoices->findDetailed($id);

        if ($invoice === null) {
            $this->notFound('That invoice could not be found.');
        }

        return $this->view('admin/invoices/show', [
            'layout'       => 'admin',
            'metaTitle'    => 'Invoice ' . (string) $invoice['invoice_number'],
            'invoice'      => $invoice,
            'items'        => $invoices->items($id),
            'payments'     => $invoices->payments($id),
            'transactions' => (new PaymentRepository())->transactionsForInvoice($id),
            'canManage'    => Auth::can('invoices.manage'),
            'canPay'       => Auth::can('payments.manage'),
        ]);
    }

    public function pdf(): Response
    {
        $id  = $this->request->routeInt('id');
        $pdf = (new InvoicePdfService())->render($id);

        if ($pdf === null) {
            $this->notFound('That invoice could not be found.');
        }

        return Response::download($pdf['content'], $pdf['filename'], 'application/pdf');
    }

    public function create(): Response
    {
        return $this->view('admin/invoices/create', [
            'layout'    => 'admin',
            'metaTitle' => 'New invoice',
            'customers' => (new UserRepository())->paginateCustomers(1, 200, '', 'active', '/admin/invoices/create')->items,
            'dueDefault' => gmdate('Y-m-d', strtotime('+7 days') ?: time()),
        ]);
    }

    public function store(): Response
    {
        $data = $this->validate([
            'user_id'  => 'required|integer|exists:users,id',
            'due_date' => 'required|date',
            'notes'    => 'max:2000',
        ], ['user_id' => 'Customer']);

        $descriptions = $this->request->stringList('item_description');
        $amounts      = $this->request->stringList('item_amount');

        $items = [];
        foreach ($descriptions as $index => $description) {
            $description = trim($description);
            $amount      = round((float) ($amounts[$index] ?? 0), 2);
            if ($description === '' || $amount <= 0) {
                continue;
            }
            $items[] = ['description' => substr($description, 0, 255), 'amount' => $amount, 'type' => 'adjustment'];
        }

        if ($items === []) {
            return $this->error('Add at least one line item with a description and an amount.', '/admin/invoices/create');
        }

        $invoiceId = (new InvoiceService())->createManual(
            (int) $data['user_id'],
            $items,
            gmdate('Y-m-d', strtotime((string) $data['due_date']) ?: time()),
            (string) ($data['notes'] ?? '')
        );

        AuditLogger::log(
            'invoice.created',
            'invoices',
            sprintf('Manual invoice created with %d line item(s)', count($items)),
            'invoice',
            $invoiceId
        );

        if ($this->request->bool('send_email')) {
            $invoice = (new InvoiceRepository())->find($invoiceId);
            if ($invoice !== null) {
                (new InvoiceService())->notifyCreated($invoice);
            }
        }

        return $this->success('Invoice created.', '/admin/invoices/' . $invoiceId);
    }

    /**
     * Records an offline/manual payment. Goes through PaymentService so the same
     * idempotency, provisioning and reactivation rules apply as for a gateway.
     */
    public function recordPayment(): Response
    {
        $id       = $this->request->routeInt('id');
        $invoices = new InvoiceRepository();
        $invoice  = $invoices->find($id);

        if ($invoice === null) {
            $this->notFound('That invoice could not be found.');
        }

        $data = $this->validate([
            'amount'    => 'required|decimal|min:0.01',
            'method'    => 'required|max:40',
            'reference' => 'max:120',
            'notes'     => 'max:500',
        ], ['method' => 'Payment method']);

        $result = (new PaymentService())->recordManualPayment(
            $id,
            round((float) $data['amount'], 2),
            (string) ($data['reference'] ?? ''),
            (string) ($data['notes'] ?? ''),
            (int) (Auth::id() ?? 0),
            preg_replace('/[^a-z0-9_]/', '', strtolower((string) $data['method'])) ?: 'manual'
        );

        if ($result['status'] === PaymentService::RESULT_REJECTED) {
            return $this->error($result['message'], '/admin/invoices/' . $id);
        }
        if ($result['status'] === PaymentService::RESULT_DUPLICATE) {
            return $this->error(
                'A payment with that reference is already recorded for this gateway, so nothing was changed.',
                '/admin/invoices/' . $id
            );
        }

        return $this->success($result['message'], '/admin/invoices/' . $id);
    }

    public function cancel(): Response
    {
        $id     = $this->request->routeInt('id');
        $reason = substr(trim((string) $this->request->post('reason', '')), 0, 255);

        if ($reason === '') {
            return $this->error('Give a reason for cancelling this invoice.', '/admin/invoices/' . $id);
        }

        if (!(new InvoiceService())->cancel($id, $reason)) {
            return $this->error(
                'This invoice cannot be cancelled because a payment has been recorded against it. Issue a refund instead.',
                '/admin/invoices/' . $id
            );
        }

        AuditLogger::log('invoice.cancelled', 'invoices', 'Invoice cancelled: ' . $reason, 'invoice', $id);

        return $this->success('Invoice cancelled.', '/admin/invoices/' . $id);
    }

    public function reopen(): Response
    {
        $id = $this->request->routeInt('id');

        if (!(new InvoiceService())->reopen($id)) {
            return $this->error('Only a cancelled invoice can be reopened.', '/admin/invoices/' . $id);
        }

        AuditLogger::log('invoice.reopened', 'invoices', 'Invoice reopened', 'invoice', $id);

        return $this->success('Invoice reopened and payable again.', '/admin/invoices/' . $id);
    }

    public function sendReminder(): Response
    {
        $id       = $this->request->routeInt('id');
        $invoices = new InvoiceRepository();
        $invoice  = $invoices->find($id);

        if ($invoice === null) {
            $this->notFound('That invoice could not be found.');
        }
        if (in_array((string) $invoice['status'], ['paid', 'cancelled', 'refunded'], true)) {
            return $this->error('This invoice does not need a reminder.', '/admin/invoices/' . $id);
        }

        $mailer = new \App\Services\MailService();
        $sent   = $mailer->sendToCustomer('invoice_reminder', (int) $invoice['user_id'], [
            'invoice_number' => (string) $invoice['invoice_number'],
            'amount'         => money((float) $invoice['balance'], (string) $invoice['currency']),
            'due_date'       => format_date((string) $invoice['due_date']),
            'days_until_due' => 'soon',
            'invoice_url'    => url('/client/invoices/' . $id),
        ], 2);

        if (!$sent) {
            return $this->error('The reminder could not be queued. Check the email settings.', '/admin/invoices/' . $id);
        }

        $invoices->incrementReminder($id);
        AuditLogger::log('invoice.reminder', 'invoices', 'Manual payment reminder sent', 'invoice', $id);

        return $this->success('Reminder queued for delivery.', '/admin/invoices/' . $id);
    }
}
