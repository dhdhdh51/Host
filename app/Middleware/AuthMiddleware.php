<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

/**
 * Requires an authenticated session. Remembers the intended URL so the user
 * lands where they wanted after signing in.
 */
final class AuthMiddleware implements Middleware
{
    public function handle(Request $request): ?Response
    {
        if (Auth::check()) {
            return null;
        }

        if ($request->isAjax()) {
            return Response::json(['success' => false, 'message' => 'Your session expired. Please sign in again.'], 401);
        }

        if ($request->method() === 'GET') {
            Session::put('_intended_url', $request->path());
        }
        Session::flash('error', 'Please sign in to continue.');

        return Response::redirect('/login');
    }
}
