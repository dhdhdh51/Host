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
 * Route level permission check, registered as `permission:orders.manage`.
 */
final class PermissionMiddleware implements Middleware
{
    public function __construct(private readonly string $permission)
    {
    }

    public function handle(Request $request): ?Response
    {
        if (Auth::can($this->permission)) {
            return null;
        }

        Logger::warning('Permission middleware denied access', [
            'permission' => $this->permission,
            'user_id'    => Auth::id(),
            'path'       => $request->path(),
        ]);

        if ($request->isAjax()) {
            return Response::json([
                'success' => false,
                'message' => 'You do not have permission to perform this action.',
            ], 403);
        }

        Session::flash('error', 'You do not have permission to access that area.');

        return Response::redirect('/admin');
    }
}
