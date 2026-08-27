<?php

declare(strict_types=1);

namespace App\Controllers\Client;

use App\Core\Controller;
use App\Core\Response;
use App\Repositories\InvoiceRepository;
use App\Repositories\UserRepository;
use App\Services\CheckoutService;
use App\Services\InvoicePdfService;
use App\Services\SettingService;
use Modules\Payments\Manual\ManualGateway;
use Modules\Payments\PaymentIntent;

final class InvoiceController extends Controller
{
    public function index(): Response
    {
        $userId = $this->requireCustomer();
        $params = $this->listParams();

        $paginator = (new InvoiceRepository())->paginateForUser(
            $userId,
            $params['page'],
            $params['perPage'],
            $params['status'],
            '/client/invoices',
            ['status' => $params['status']]
        );

        return $this->view('client/invoices', [
            'layout'    => 'client',
            'metaTitle' => 'Invoices',
            'paginator' => $paginator,
            'status'    => $params['status'],
        ]);
    }

    public function show(): Response
    {
        $userId  = $this->requireCustomer();
        $id      = $this->request->routeInt('id');
        $repo    = new InvoiceRepository();
        $invoice = $repo->findForUser($id, $userId);

        if ($invoice === null) {
            $this->notFound('That invoice could not be found.');
        }

        $checkout = new CheckoutService();
        $gateways = $checkout->gateways()->available();

        // ?pay=<gateway> arrives from checkout: pre-select that method.
        $preselect = (string) $this->request->query('pay', '');
        if ($preselect !== '' && !isset($gateways[$preselect])) {
            $preselect = '';
        }

        return $this->view('client/invoice', [
            'layout'         => 'client',
            'metaTitle'      => 'Invoice ' . (string) $invoice['invoice_number'],
            'invoice'        => $invoice,
            'items'          => $repo->items($id),
            'payments'       => $repo->payments($id),
            'gateways'       => $gateways,
            'defaultGateway' => $preselect !== '' ? $preselect : $checkout->gateways()->defaultKey(),
            'manualNotes'    => (string) SettingService::get('payment.manual.instructions', ''),
            'payable'        => round((float) $invoice['balance'], 2) > 0
                && !in_array((string) $invoice['status'], ['cancelled', 'paid', 'refunded'], true),
        ]);
    }

    public function pdf(): Response
    {
        $userId  = $this->requireCustomer();
        $id      = $this->request->routeInt('id');
        $invoice = (new InvoiceRepository())->findForUser($id, $userId);

        if ($invoice === null) {
            $this->notFound('That invoice could not be found.');
        }

        $pdf = (new InvoicePdfService())->render($id);
        if ($pdf === null) {
            return $this->error('The PDF could not be generated. Please try again.', '/client/invoices/' . $id);
        }

        return Response::download($pdf['content'], $pdf['filename'], 'application/pdf');
    }

    /**
     * Starts a payment. Renders a hand-off page for redirect/JS gateways rather
     * than trusting the browser with any amount.
     */
    public function pay(): Response
    {
        $userId  = $this->requireCustomer();
        $id      = $this->request->routeInt('id');
        $invoice = (new InvoiceRepository())->findForUser($id, $userId);

        if ($invoice === null) {
            $this->notFound('That invoice could not be found.');
        }
        if (round((float) $invoice['balance'], 2) <= 0) {
            return $this->error('This invoice is already settled.', '/client/invoices/' . $id);
        }
        if (in_array((string) $invoice['status'], ['cancelled', 'refunded'], true)) {
            return $this->error('This invoice cannot be paid. Please contact support.', '/client/invoices/' . $id);
        }

        $gatewayKey = (string) $this->request->post('gateway', '');
        $checkout   = new CheckoutService();
        $intent     = $checkout->begin($invoice, $gatewayKey);

        if ($intent->failed()) {
            return $this->error($intent->message, '/client/invoices/' . $id);
        }

        if ($intent->mode === PaymentIntent::MODE_INSTRUCTIONS) {
            return $this->view('client/payment-instructions', [
                'layout'    => 'client',
                'metaTitle' => 'Payment instructions',
                'invoice'   => $invoice,
                'intent'    => $intent,
            ]);
        }

        if ($intent->mode === PaymentIntent::MODE_REDIRECT) {
            return Response::redirect($intent->url);
        }

        return $this->view('client/payment-redirect', [
            'layout'    => 'blank',
            'metaTitle' => 'Redirecting to payment',
            'invoice'   => $invoice,
            'intent'    => $intent,
            'customer'  => (new UserRepository())->find($userId),
        ]);
    }

    /**
     * Gateway return URL. The verification happens server-side; the query string
     * only tells us which transaction to ask about.
     */
    public function gatewayReturn(): Response
    {
        $userId  = $this->requireCustomer();
        $id      = $this->request->routeInt('id');
        $gateway = (string) $this->request->routeParam('gateway', '');
        $invoice = (new InvoiceRepository())->findForUser($id, $userId);

        if ($invoice === null) {
            $this->notFound('That invoice could not be found.');
        }

        $result = (new CheckoutService())->handleReturn($gateway, $this->request->all(), $id);

        if ($result['paid']) {
            return $this->success(
                'Payment confirmed. ' . ($invoice['order_id'] !== null
                    ? 'Your hosting is being set up now and you will receive an email when it is live.'
                    : 'Thank you.'),
                '/client/invoices/' . $id
            );
        }

        if ($result['status'] === 'pending') {
            return $this->success($result['message'], '/client/invoices/' . $id);
        }

        return $this->error($result['message'], '/client/invoices/' . $id);
    }

    /**
     * Customer reports an offline bank transfer. Nothing is marked paid here.
     */
    public function reportTransfer(): Response
    {
        $userId  = $this->requireCustomer();
        $id      = $this->request->routeInt('id');
        $invoice = (new InvoiceRepository())->findForUser($id, $userId);

        if ($invoice === null) {
            $this->notFound('That invoice could not be found.');
        }

        $data = $this->validate([
            'reference' => 'required|max:100',
            'note'      => 'max:500',
        ], ['reference' => 'Transfer reference']);

        (new ManualGateway())->reportTransfer(
            $id,
            (string) $data['reference'],
            (string) ($data['note'] ?? '')
        );

        return $this->success(
            'Thanks - we have passed your reference to our billing team. Your services stay active while we confirm the transfer.',
            '/client/invoices/' . $id
        );
    }
}
