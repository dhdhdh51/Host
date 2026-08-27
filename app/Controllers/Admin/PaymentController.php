<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Response;
use App\Repositories\PaymentRepository;
use App\Services\PaymentService;
use Modules\Payments\GatewayManager;

final class PaymentController extends Controller
{
    public function index(): Response
    {
        $params   = $this->listParams();
        $payments = new PaymentRepository();
        $gateway  = substr(trim((string) $this->request->query('gateway', '')), 0, 40);

        $paginator = $payments->paginateAdmin(
            $params['page'],
            $params['perPage'],
            $params['search'],
            $gateway,
            '/admin/payments',
            ['q' => $params['search'], 'gateway' => $gateway]
        );

        return $this->view('admin/payments/index', [
            'layout'    => 'admin',
            'metaTitle' => 'Payments',
            'paginator' => $paginator,
            'search'    => $params['search'],
            'gateway'   => $gateway,
            'gateways'  => $payments->distinctGateways(),
            'byGateway' => $payments->byGateway(90),
        ]);
    }

    public function show(): Response
    {
        $id       = $this->request->routeInt('id');
        $payments = new PaymentRepository();
        $payment  = $payments->findDetailed($id);

        if ($payment === null) {
            $this->notFound('That payment could not be found.');
        }

        $gateway    = (new GatewayManager())->get((string) $payment['gateway']);
        $refundable = round((float) $payment['amount'] - (float) $payment['refunded_amount'], 2);

        return $this->view('admin/payments/show', [
            'layout'         => 'admin',
            'metaTitle'      => 'Payment #' . $id,
            'payment'        => $payment,
            'refunds'        => $payments->refundsFor($id),
            'refundable'     => max(0.0, $refundable),
            'apiRefunds'     => $gateway !== null && $gateway->supportsRefund(),
            'gatewayLabel'   => $gateway !== null ? $gateway->label() : ucfirst((string) $payment['gateway']),
            'canRefund'      => Auth::can('payments.manage'),
        ]);
    }

    /**
     * Issues a refund.
     *
     * When the gateway supports API refunds we call it first and only record the
     * refund locally if the provider accepted it, so our ledger never claims a
     * refund the customer did not receive.
     */
    public function refund(): Response
    {
        $id       = $this->request->routeInt('id');
        $payments = new PaymentRepository();
        $payment  = $payments->find($id);

        if ($payment === null) {
            $this->notFound('That payment could not be found.');
        }

        $data = $this->validate([
            'amount'         => 'required|decimal|min:0.01',
            'reason'         => 'required|max:255',
            'service_action' => 'required|in:none,suspend,terminate',
            'via_gateway'    => 'boolean',
        ], ['service_action' => 'Service action']);

        $amount = round((float) $data['amount'], 2);
        $reason = (string) $data['reason'];
        $staffId = (int) (Auth::id() ?? 0);

        $gatewayRefundId = null;
        $gateway         = (new GatewayManager())->get((string) $payment['gateway']);

        if ($this->request->bool('via_gateway')) {
            if ($gateway === null || !$gateway->supportsRefund()) {
                return $this->error(
                    'This gateway does not support API refunds. Refund in the gateway dashboard, then record it here without the API option.',
                    '/admin/payments/' . $id
                );
            }

            $result = $gateway->refundPayment($payment, $amount, $reason);
            if (!$result->paid) {
                return $this->error($result->message, '/admin/payments/' . $id);
            }
            $gatewayRefundId = $result->transactionId;
        }

        $outcome = (new PaymentService())->refund(
            $id,
            $amount,
            $reason,
            (string) $data['service_action'],
            $staffId,
            $gatewayRefundId
        );

        return $outcome['success']
            ? $this->success($outcome['message'], '/admin/payments/' . $id)
            : $this->error($outcome['message'], '/admin/payments/' . $id);
    }
}
