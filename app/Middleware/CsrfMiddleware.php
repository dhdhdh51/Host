<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Csrf;
use App\Core\Logger;
use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

/**
 * Verifies the CSRF token on every state-changing request.
 *
 * Webhook routes are excluded here and instead authenticate with gateway
 * signatures (see modules/payments/*), because they are server-to-server calls
 * that cannot carry a session token.
 */
final class CsrfMiddleware implements Middleware
{
    /** @var list<string> path prefixes exempt from CSRF (signature-verified instead) */
    private const EXEMPT_PREFIXES = ['/webhook/'];

    public function handle(Request $request): ?Response
    {
        if (in_array($request->realMethod(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return null;
        }

        foreach (self::EXEMPT_PREFIXES as $prefix) {
            if (str_starts_with($request->path(), $prefix)) {
                return null;
            }
        }

        if (Csrf::check($request)) {
            return null;
        }

        Logger::warning('CSRF token mismatch', [
            'path' => $request->path(),
            'ip'   => Request::clientIp(),
        ]);

        if ($request->isAjax()) {
            return Response::json([
                'success' => false,
                'message' => 'Your session expired. Please refresh the page and try again.',
            ], 419);
        }

        Session::flash('error', 'Your session expired. Please try again.');

        return Response::back('/');
    }
}
