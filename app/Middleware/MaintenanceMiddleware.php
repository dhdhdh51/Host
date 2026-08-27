<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\SettingService;

/**
 * Maintenance mode: customers see a branded notice, staff keep working.
 *
 * A configurable bypass key allows an administrator to reach the site before
 * signing in (?bypass=<key>), which is stored in the session for the visit.
 */
final class MaintenanceMiddleware implements Middleware
{
    public function handle(Request $request): ?Response
    {
        if (!(bool) SettingService::get('maintenance.enabled', false)) {
            return null;
        }

        // Admin panel, auth and webhooks stay reachable so the site can be recovered.
        foreach (['/admin', '/login', '/logout', '/webhook', '/install'] as $allowed) {
            if ($request->path() === $allowed || str_starts_with($request->path(), $allowed . '/')) {
                return null;
            }
        }

        if (Auth::isStaff()) {
            return null;
        }

        $bypassKey = (string) SettingService::get('maintenance.bypass_key', '');
        if ($bypassKey !== '') {
            $provided = (string) $request->query('bypass', '');
            if ($provided !== '' && hash_equals($bypassKey, $provided)) {
                \App\Core\Session::put('_maintenance_bypass', true);

                return null;
            }
            if (\App\Core\Session::get('_maintenance_bypass') === true) {
                return null;
            }
        }

        return Response::html(View::render('errors/maintenance', [
            'layout'    => 'blank',
            'metaTitle' => 'Scheduled maintenance',
            'message'   => (string) SettingService::get(
                'maintenance.message',
                'We are performing scheduled maintenance and will be back shortly.'
            ),
            'brandName' => SettingService::get('branding.site_name', 'HostFlow'),
        ]), 503);
    }
}
