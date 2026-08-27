<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Logger;
use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

/**
 * Admin/staff area guard. Customers never reach admin routes.
 */
final class AdminMiddleware implements Middleware
{
    public function handle(Request $request): ?Response
    {
        $user = Auth::user();
        if ($user === null) {
            if ($request->method() === 'GET') {
                Session::put('_intended_url', $request->path());
            }

            return Response::redirect('/login');
        }

        if (!in_array((string) $user['type'], ['admin', 'staff'], true)) {
            Logger::warning('Customer attempted admin access', [
                'user_id' => (int) $user['id'],
                'path'    => $request->path(),
            ]);

            return Response::redirect('/client');
        }

        return null;
    }
}
