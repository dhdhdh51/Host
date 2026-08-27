<?php

declare(strict_types=1);

namespace App\Controllers\Client;

use App\Core\Controller;
use App\Core\Response;
use App\Repositories\InvoiceRepository;
use App\Repositories\UserRepository;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\SettingService;
use RuntimeException;

/**
 * Checkout.
 *
 * The POST handler never reads a price from the request. It re-quotes the cart
 * server-side, writes the order/services/invoice in one transaction, and only
 * then starts a gateway payment. Provisioning waits for verified money.
 */
final class CheckoutController extends Controller
{
    public function show(): Response
    {
        $userId = $this->requireCustomer();
        $cart   = new CartService();

        if ($cart->isEmpty()) {
            return $this->error('Your cart is empty. Choose a hosting plan to get started.', '/hosting');
        }

        $customer = (new UserRepository())->findCustomerWithProfile($userId);
        $quote    = $cart->quote($customer);
        $checkout = new CheckoutService();

        return $this->view('client/checkout', [
            'layout'         => 'client',
            'metaTitle'      => 'Checkout',
            'items'          => $cart->items(),
            'quote'          => $quote,
            'customer'       => $customer,
            'gateways'       => $checkout->gateways()->available(),
            'defaultGateway' => $checkout->gateways()->defaultKey(),
            'termsUrl'       => url('/terms'),
        ]);
    }

    public function place(): Response
    {
        $userId = $this->requireCustomer();
        $cart   = new CartService();

        if ($cart->isEmpty()) {
            return $this->error('Your cart is empty.', '/hosting');
        }

        if (!$this->request->bool('accept_terms')) {
            return $this->error('Please accept the terms of service to complete your order.', '/checkout');
        }

        $customer = (new UserRepository())->findCustomerWithProfile($userId);
        $notes    = substr(trim((string) $this->request->post('notes', '')), 0, 1000);

        try {
            $result = (new OrderService())->place(
                $userId,
                $cart->items(),
                $customer,
                $cart->couponCode(),
                $notes
            );
        } catch (RuntimeException $e) {
            return $this->error($e->getMessage(), '/cart');
        }

        // The cart has become an order; clearing it prevents a double submit.
        $cart->clear();

        $invoices = new InvoiceRepository();
        $invoice  = $invoices->find($result['invoice_id']);
        if ($invoice === null) {
            return $this->error('Your order was placed but its invoice could not be loaded. Please check your invoices.', '/client/invoices');
        }

        // Free order (100% coupon or trial): settle and provision immediately.
        if ((new OrderService())->isFree((float) $invoice['total'])) {
            (new PaymentService())->settleFreeInvoice($result['invoice_id']);

            return $this->success(
                'Order placed. No payment was required and your hosting is being set up now.',
                '/client/services'
            );
        }

        $gatewayKey = (string) $this->request->post('gateway', SettingService::get('payment.default_gateway', 'manual'));

        return $this->success(
            'Order ' . $result['order_number'] . ' created. Complete the payment to activate your hosting.',
            '/client/invoices/' . $result['invoice_id'] . '?pay=' . urlencode($gatewayKey)
        );
    }
}
