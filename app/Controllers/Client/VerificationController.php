<?php

declare(strict_types=1);

namespace App\Controllers\Client;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\RateLimiter;
use App\Core\Response;
use App\Services\AuthService;

/**
 * Shown when a customer signs in with an unverified address.
 */
final class VerificationController extends Controller
{
    public function show(): Response
    {
        $user = Auth::user();
        if ($user === null) {
            return Response::redirect('/login');
        }
        if (!empty($user['email_verified_at'])) {
            return Response::redirect('/client');
        }

        return $this->view('client/verify-email', [
            'layout'    => 'auth',
            'metaTitle' => 'Verify your email',
            'email'     => (string) $user['email'],
        ]);
    }

    public function resend(): Response
    {
        $user = Auth::user();
        if ($user === null) {
            return Response::redirect('/login');
        }
        if (!empty($user['email_verified_at'])) {
            return $this->success('Your email address is already verified.', '/client');
        }

        if (!RateLimiter::attempt('verify:' . (int) $user['id'], 4, 3600)) {
            return $this->error('We have already sent several verification emails. Please check your inbox and spam folder.', '/client/verify-email');
        }

        (new AuthService())->sendVerificationEmail((int) $user['id']);

        return $this->success('A fresh verification link is on its way to ' . (string) $user['email'] . '.', '/client/verify-email');
    }
}
