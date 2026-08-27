<?php

declare(strict_types=1);

namespace App\Controllers\PublicSite;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\ProductRepository;
use App\Repositories\UserRepository;
use App\Services\CartService;

/**
 * Shopping cart. Works for guests (the session holds only ids) and hands over to
 * checkout once the visitor has an account.
 */
final class CartController extends Controller
{
    public function show(): Response
    {
        $cart  = new CartService();
        $quote = $cart->quote($this->billingProfile());

        return $this->view('public/cart', [
            'layout'    => 'public',
            'metaTitle' => 'Your cart',
            'items'     => $cart->items(),
            'quote'     => $quote,
            'cycles'    => billing_cycles(),
            'loggedIn'  => Auth::check(),
        ]);
    }

    public function add(): Response
    {
        $data = $this->validate([
            'product_id' => 'required|integer',
            'cycle'      => 'required|max:20',
            'domain'     => 'max:253',
        ], ['domain' => 'Domain name']);

        $result = (new CartService())->add(
            (int) $data['product_id'],
            (string) $data['cycle'],
            (string) ($data['domain'] ?? '')
        );

        if ($this->request->isAjax()) {
            return $this->json($result, $result['success'] ? 200 : 422);
        }

        if (!$result['success']) {
            return $this->error($result['message']);
        }

        return $this->success($result['message'], '/cart');
    }

    public function remove(): Response
    {
        $index = (int) $this->request->post('index', -1);
        (new CartService())->remove($index);

        return $this->success('Item removed from your cart.', '/cart');
    }

    public function updateCycle(): Response
    {
        $index = (int) $this->request->post('index', -1);
        $cycle = (string) $this->request->post('cycle', '');

        if (!(new CartService())->updateCycle($index, $cycle)) {
            return $this->error('That billing cycle is not available for this plan.', '/cart');
        }

        return $this->success('Billing cycle updated.', '/cart');
    }

    public function applyCoupon(): Response
    {
        $code = strtoupper(trim((string) $this->request->post('coupon_code', '')));
        if ($code === '') {
            return $this->error('Enter a coupon code.', '/cart');
        }

        // Coupon guessing is throttled per IP.
        if (!RateLimiter::attempt('coupon:' . Request::clientIp(), 20, 900)) {
            return $this->error('Too many coupon attempts. Please try again in a few minutes.', '/cart');
        }

        $cart = new CartService();
        if ($cart->isEmpty()) {
            return $this->error('Add a plan to your cart before applying a coupon.', '/cart');
        }

        $cart->setCoupon($code);
        $quote = $cart->quote($this->billingProfile());

        if ($quote['coupon'] === null) {
            return $this->error(
                $quote['coupon_message'] !== '' ? $quote['coupon_message'] : 'That coupon could not be applied.',
                '/cart'
            );
        }

        return $this->success($quote['coupon_message'], '/cart');
    }

    public function removeCoupon(): Response
    {
        (new CartService())->clearCoupon();

        return $this->success('Coupon removed.', '/cart');
    }

    public function clear(): Response
    {
        (new CartService())->clear();

        return $this->success('Your cart is empty.', '/hosting');
    }

    /**
     * Billing address used for tax, when the visitor is signed in.
     *
     * @return array<string,mixed>|null
     */
    private function billingProfile(): ?array
    {
        $userId = Auth::id();
        if ($userId === null || $userId <= 0) {
            return null;
        }

        return (new UserRepository())->findCustomerWithProfile($userId);
    }
}
