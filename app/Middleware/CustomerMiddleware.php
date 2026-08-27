<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\SettingService;

/**
 * Customer area guard. Staff accounts are redirected to the admin panel rather
 * than being shown a customer dashboard they have no records in.
 */
final class CustomerMiddleware implements Middleware
{
    public function handle(Request $request): ?Response
    {
        $user = Auth::user();
        if ($user === null) {
            return Response::redirect('/login');
        }

        if ((string) $user['type'] !== 'customer') {
            return Response::redirect('/admin');
        }

        // Optional gate: force email verification before using the panel.
        if (
            (bool) SettingService::get('security.require_email_verification', true)
            && empty($user['email_verified_at'])
            && !in_array($request->path(), ['/client/verify-email', '/client/verify-email/resend', '/logout'], true)
        ) {
            Session::flash('warning', 'Please verify your email address to unlock your account.');

            return Response::redirect('/client/verify-email');
        }

        return null;
    }
}
