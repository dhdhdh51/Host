<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Request;
use App\Repositories\CouponRepository;
use App\Repositories\InvoiceRepository;
use App\Repositories\OrderRepository;
use App\Repositories\ProductRepository;
use App\Repositories\ServerRepository;
use App\Repositories\ServiceRepository;
use RuntimeException;

/**
 * Turns a cart into an order, its service records and its invoice.
 *
 * The whole thing runs in one transaction: either the customer gets an order,
 * services and a payable invoice, or nothing is written at all. Provisioning is
 * deliberately NOT started here - that only happens after a payment has been
 * verified server-side (see PaymentService).
 */
final class OrderService
{
    private Database $db;

    private OrderRepository $orders;

    private ServiceRepository $services;

    private ProductRepository $products;

    private ServerRepository $servers;

    private InvoiceRepository $invoices;

    private InvoiceService $invoiceService;

    private CouponService $coupons;

    private CouponRepository $couponRepo;

    private PricingService $pricing;

    public function __construct(
        ?Database $db = null,
        ?OrderRepository $orders = null,
        ?ServiceRepository $services = null,
        ?ProductRepository $products = null,
        ?ServerRepository $servers = null,
        ?InvoiceRepository $invoices = null,
        ?InvoiceService $invoiceService = null,
        ?CouponService $coupons = null,
        ?CouponRepository $couponRepo = null,
        ?PricingService $pricing = null
    ) {
        $this->db             = $db ?? Database::instance();
        $this->orders         = $orders ?? new OrderRepository();
        $this->services       = $services ?? new ServiceRepository();
        $this->products       = $products ?? new ProductRepository();
        $this->servers        = $servers ?? new ServerRepository();
        $this->invoices       = $invoices ?? new InvoiceRepository();
        $this->invoiceService = $invoiceService ?? new InvoiceService();
        $this->coupons        = $coupons ?? new CouponService();
        $this->couponRepo     = $couponRepo ?? new CouponRepository();
        $this->pricing        = $pricing ?? new PricingService();
    }

    /**
     * @param list<array{product_id:int,cycle:string,domain:string}> $lines
     * @param array<string,mixed>|null                               $customer billing profile for tax
     * @return array{order_id:int,invoice_id:int,order_number:string,total:float}
     * @throws RuntimeException with a message safe to show the customer
     */
    public function place(int $userId, array $lines, ?array $customer, string $couponCode, string $notes = ''): array
    {
        if ($lines === []) {
            throw new RuntimeException('Your cart is empty.');
        }

        // Re-quote server side. Anything the browser sent about prices is ignored.
        $quote = $this->pricing->quote($lines, $customer, $couponCode, $userId);

        if ($quote['items'] === []) {
            throw new RuntimeException(
                $quote['errors'][0] ?? 'The plans in your cart are no longer available.'
            );
        }
        if ($quote['errors'] !== []) {
            throw new RuntimeException($quote['errors'][0]);
        }

        // Domains are re-checked at commit time: another customer may have
        // ordered the same domain while this cart sat in a session.
        foreach ($quote['items'] as $item) {
            if ($item['domain'] !== '' && $this->services->domainInUse($item['domain'])) {
                throw new RuntimeException(
                    sprintf('%s is already hosted with us and cannot be ordered again.', $item['domain'])
                );
            }
        }

        $result = $this->db->transaction(function () use ($userId, $quote, $notes): array {
            $orderNumber = $this->nextOrderNumber();

            $orderId = $this->db->insert('orders', [
                'order_number'        => $orderNumber,
                'user_id'             => $userId,
                'status'              => 'awaiting_payment',
                'provisioning_status' => 'pending',
                'currency'            => (string) $quote['currency'],
                'subtotal'            => $this->money((float) $quote['subtotal']),
                'setup_fees'          => $this->money((float) $quote['setup_fees']),
                'discount'            => $this->money((float) $quote['discount']),
                'tax'                 => $this->money((float) $quote['tax']),
                'total'               => $this->money((float) $quote['total']),
                'coupon_id'           => $quote['coupon'] !== null ? (int) $quote['coupon']['id'] : null,
                'coupon_code'         => $quote['coupon'] !== null ? (string) $quote['coupon']['code'] : null,
                'ip_address'          => Request::clientIp(),
                'user_agent'          => Request::userAgent(),
                'notes'               => $notes !== '' ? substr($notes, 0, 2000) : null,
            ]);

            $serviceIdsByIndex = [];

            foreach ($quote['items'] as $index => $item) {
                $product = $item['product'];

                // Pin the server now so the customer-facing record is complete
                // even before provisioning runs. The queue re-checks capacity.
                $server   = $this->servers->selectForProvisioning(
                    $product['server_id'] === null ? null : (int) $product['server_id']
                );
                $serverId = $server === null ? null : (int) $server['id'];

                $trialDays = (int) $item['trial_days'];
                $dueDate   = $trialDays > 0
                    ? gmdate('Y-m-d', strtotime('+' . $trialDays . ' days') ?: time())
                    : PricingService::advanceDueDate(gmdate('Y-m-d'), (string) $item['cycle']);

                $serviceId = $this->db->insert('services', [
                    'user_id'             => $userId,
                    'order_id'            => $orderId,
                    'product_id'          => (int) $product['id'],
                    'server_id'           => $serverId,
                    'domain'              => $item['domain'] !== '' ? $item['domain'] : ('pending-' . $orderNumber . '-' . $index),
                    'cyberpanel_package'  => (string) ($product['cyberpanel_package'] ?? ''),
                    'status'              => 'pending',
                    'provisioning_status' => (int) $product['auto_provision'] === 1 ? 'pending' : 'not_required',
                    'billing_cycle'       => (string) $item['cycle'],
                    'currency'            => (string) $quote['currency'],
                    'amount'              => $this->money((float) $item['unit_price']),
                    'setup_fee'           => $this->money((float) $item['setup_fee']),
                    'registration_date'   => gmdate('Y-m-d'),
                    'next_due_date'       => $dueDate,
                    'trial_ends_at'       => $trialDays > 0 ? $dueDate : null,
                    'auto_renew'          => (string) $item['cycle'] === 'onetime' ? 0 : 1,
                ]);

                $serviceIdsByIndex[$index] = $serviceId;

                $this->db->insert('order_items', [
                    'order_id'      => $orderId,
                    'product_id'    => (int) $product['id'],
                    'service_id'    => $serviceId,
                    'description'   => substr((string) $item['name'] . ' (' . cycle_label((string) $item['cycle']) . ')', 0, 255),
                    'domain'        => $item['domain'] !== '' ? $item['domain'] : null,
                    'billing_cycle' => (string) $item['cycle'],
                    'quantity'      => 1,
                    'unit_price'    => $this->money((float) $item['unit_price']),
                    'setup_fee'     => $this->money((float) $item['setup_fee']),
                    'discount'      => $this->money((float) $item['discount']),
                    'tax'           => $this->money((float) $item['tax']),
                    'total'         => $this->money((float) $item['line_total']),
                ]);
            }

            $order     = ['id' => $orderId, 'user_id' => $userId];
            $invoiceId = $this->invoiceService->createForOrder($order, $quote, $serviceIdsByIndex);

            if ($quote['coupon'] !== null) {
                $this->coupons->recordRedemption(
                    (int) $quote['coupon']['id'],
                    $userId,
                    $orderId,
                    (float) $quote['discount']
                );
            }

            foreach ($quote['items'] as $item) {
                $this->products->incrementSold((int) $item['product']['id']);
            }

            return [
                'order_id'     => $orderId,
                'invoice_id'   => $invoiceId,
                'order_number' => $orderNumber,
                'total'        => (float) $quote['total'],
            ];
        });

        // Notifications happen after commit so a mail failure cannot roll back an order.
        $this->notifyPlaced($userId, $result);

        AuditLogger::log(
            'order.created',
            'orders',
            sprintf('Order %s placed for %s', $result['order_number'], money($result['total'])),
            'order',
            $result['order_id'],
            $userId
        );

        return $result;
    }

    /**
     * A zero-total order (100% coupon or free trial) needs no payment: mark it
     * paid and let the provisioning queue take over.
     */
    public function isFree(float $total): bool
    {
        return $total <= 0.009;
    }

    public function cancel(int $orderId, string $reason, ?int $actorId = null): bool
    {
        $order = $this->orders->find($orderId);
        if ($order === null) {
            return false;
        }
        if (in_array((string) $order['status'], ['active', 'paid', 'processing'], true)) {
            return false;
        }

        $this->db->transaction(function () use ($orderId, $order, $reason): void {
            $this->db->update(
                'orders',
                [
                    'status'       => 'cancelled',
                    'cancelled_at' => gmdate('Y-m-d H:i:s'),
                    'admin_notes'  => trim(((string) ($order['admin_notes'] ?? '')) . "\nCancelled: " . $reason),
                ],
                'id = :oid',
                ['oid' => $orderId]
            );

            // Pending services never existed on a server, so they are simply cancelled.
            $this->db->query(
                'UPDATE services SET status = "cancelled", cancelled_at = UTC_TIMESTAMP(), cancellation_reason = ?
                 WHERE order_id = ? AND status IN ("pending","failed")',
                [substr($reason, 0, 255), $orderId]
            );

            $invoice = $this->orders->invoiceFor($orderId);
            if ($invoice !== null && (float) $invoice['paid_amount'] <= 0) {
                $this->invoiceService->cancel((int) $invoice['id'], 'Order cancelled: ' . $reason);
            }
        });

        AuditLogger::log(
            'order.cancelled',
            'orders',
            sprintf('Order %s cancelled (%s)', (string) $order['order_number'], $reason),
            'order',
            $orderId,
            $actorId
        );

        return true;
    }

    public function nextOrderNumber(): string
    {
        $prefix = (string) SettingService::get('billing.order_prefix', 'ORD-');

        // Date + random suffix: readable, unguessable and collision resistant
        // without needing another sequence counter.
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $candidate = $prefix . gmdate('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
            if ($this->orders->findBy('order_number', $candidate) === null) {
                return $candidate;
            }
        }

        return $prefix . gmdate('ymdHis');
    }

    /**
     * @param array{order_id:int,invoice_id:int,order_number:string,total:float} $result
     */
    private function notifyPlaced(int $userId, array $result): void
    {
        $mailer  = new MailService();
        $invoice = $this->invoices->find($result['invoice_id']);

        try {
            $mailer->sendToCustomer('order_confirmation', $userId, [
                'order_number'   => $result['order_number'],
                'order_total'    => money($result['total']),
                'invoice_number' => (string) ($invoice['invoice_number'] ?? ''),
                'invoice_url'    => url('/client/invoices/' . $result['invoice_id']),
            ], 3);

            $customer = $this->db->selectOne('SELECT first_name, last_name, email FROM users WHERE id = ?', [$userId]);
            $mailer->sendToAdmin('admin_new_order', [
                'order_number'   => $result['order_number'],
                'customer_name'  => trim(((string) ($customer['first_name'] ?? '')) . ' ' . ((string) ($customer['last_name'] ?? ''))),
                'customer_email' => (string) ($customer['email'] ?? ''),
                'order_total'    => money($result['total']),
                'admin_url'      => url('/admin/orders/' . $result['order_id']),
            ]);
        } catch (\Throwable $e) {
            Logger::error('Order notification failed', ['error' => $e->getMessage(), 'order_id' => $result['order_id']]);
        }

        NotificationService::push(
            $userId,
            NotificationService::ORDER_UPDATE,
            'Order ' . $result['order_number'] . ' received',
            'Complete the payment to start provisioning.',
            '/client/invoices/' . $result['invoice_id']
        );
    }

    private function money(float $amount): string
    {
        return number_format(round($amount, 2), 2, '.', '');
    }
}
