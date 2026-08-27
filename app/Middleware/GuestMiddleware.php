<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;

/**
 * Keeps signed-in users away from login/registration screens.
 */
final class GuestMiddleware implements Middleware
{
    public function handle(Request $request): ?Response
    {
        if (!Auth::check()) {
            return null;
        }

        return Response::redirect(Auth::isStaff() ? '/admin' : '/client');
    }
}
