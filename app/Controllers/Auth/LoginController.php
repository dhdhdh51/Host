<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Response;
use App\Core\Session;
use App\Services\AuthService;
use App\Services\CartService;

final class LoginController extends Controller
{
    public function show(): Response
    {
        return $this->view('auth/login', [
            'layout'    => 'auth',
            'metaTitle' => 'Sign in',
            'intended'  => (string) Session::get('_intended_url', ''),
        ]);
    }

    public function login(): Response
    {
        $data = $this->validate([
            'email'    => 'required|email|max:190',
            'password' => 'required|max:200',
        ]);

        $result = (new AuthService())->attemptLogin((string) $data['email'], (string) $data['password']);

        if (!$result['success']) {
            Session::flashErrors(['email' => $result['message']], ['email' => $data['email']]);

            return $this->error($result['message'], '/login');
        }

        // New session id on privilege change; new CSRF token with it.
        Csrf::rotate();

        $intended = (string) Session::get('_intended_url', '');
        Session::forget('_intended_url');

        // A visitor who filled a cart before signing in continues to checkout.
        if ((new CartService())->count() > 0 && Auth::isCustomer()) {
            return $this->success('Welcome back. Your cart is ready.', '/checkout');
        }

        if ($intended !== '' && str_starts_with($intended, '/') && !str_starts_with($intended, '//')) {
            return Response::redirect($intended);
        }

        return $this->success('Welcome back.', Auth::isStaff() ? '/admin' : '/client');
    }

    public function logout(): Response
    {
        (new AuthService())->logout();

        return Response::redirect('/login');
    }
}
