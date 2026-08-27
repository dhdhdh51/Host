<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

/**
 * Guards destructive/global configuration: settings, staff, roles, backups,
 * gateway credentials and server credentials.
 */
final class SuperAdminMiddleware implements Middleware
{
    public function handle(Request $request): ?Response
    {
        if (Auth::isSuperAdmin()) {
            return null;
        }

        if ($request->isAjax()) {
            return Response::json([
                'success' => false,
                'message' => 'Only a super administrator can perform this action.',
            ], 403);
        }

        Session::flash('error', 'Only a super administrator can access that area.');

        return Response::redirect('/admin');
    }
}
