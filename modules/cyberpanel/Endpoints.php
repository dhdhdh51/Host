<?php

declare(strict_types=1);

namespace Modules\CyberPanel;

use App\Services\SettingService;

/**
 * CyberPanel action catalogue.
 *
 * CyberPanel exposes two HTTP surfaces and this class is the single place that
 * knows which action lives on which one:
 *
 *  1. The legacy REST API mounted at `/api/<action>` (see CyberPanel's
 *     `api/urls.py`). It authenticates with `adminUser` + `adminPass` in the
 *     JSON body.
 *  2. The controller-style Cloud API mounted at `/cloudAPI/` (see CyberPanel's
 *     `cloudAPI/urls.py` + `cloudAPI/views.py`). It authenticates with the
 *     administrator's API token in the `Authorization` header and dispatches on
 *     a `controller` field in the JSON body. `serverUserName` must be `admin`.
 *
 * Every action declares the response key CyberPanel uses to report success,
 * because the API returns HTTP 200 with a status flag in the body rather than
 * meaningful HTTP status codes.
 *
 * Endpoint paths/controllers can be overridden per installation from
 * Admin -> Settings -> CyberPanel (`cyberpanel.endpoints` JSON) for builds that
 * renamed or moved an action. Nothing here is invented: each entry maps to a
 * route that exists in CyberPanel's source.
 *
 * @phpstan-type ActionSpec array{surface:string,path:string,success_key:string,method:string,retryable:bool,auth:string}
 */
final class Endpoints
{
    public const SURFACE_REST  = 'rest';
    public const SURFACE_CLOUD = 'cloud';

    /**
     * Auth style per action.
     *  - `admin_pass`  : adminUser + adminPass in the body (legacy REST API)
     *  - `named_pass`  : username + password in the body (only cyberPanelVersion)
     *  - `token`       : Authorization header token (Cloud API)
     */
    public const AUTH_ADMIN_PASS = 'admin_pass';
    public const AUTH_NAMED_PASS = 'named_pass';
    public const AUTH_TOKEN      = 'token';

    /**
     * @return array<string,array{surface:string,path:string,success_key:string,method:string,retryable:bool,auth:string}>
     */
    public static function defaults(): array
    {
        return [
            // ---- Legacy REST API (/api/...) --------------------------------
            'verify_connection' => [
                'surface'     => self::SURFACE_REST,
                'path'        => 'verifyConn',
                'success_key' => 'verifyConn',
                'method'      => 'POST',
                'retryable'   => true,
                'auth'        => self::AUTH_ADMIN_PASS,
            ],
            'create_website' => [
                'surface'     => self::SURFACE_REST,
                'path'        => 'createWebsite',
                'success_key' => 'createWebSiteStatus',
                'method'      => 'POST',
                // Never auto-retried: a partial success would leave a stray account.
                'retryable'   => false,
                'auth'        => self::AUTH_ADMIN_PASS,
            ],
            'delete_website' => [
                'surface'     => self::SURFACE_REST,
                'path'        => 'deleteWebsite',
                'success_key' => 'websiteDeleteStatus',
                'method'      => 'POST',
                'retryable'   => false,
                'auth'        => self::AUTH_ADMIN_PASS,
            ],
            'website_status' => [
                'surface'     => self::SURFACE_REST,
                'path'        => 'submitWebsiteStatus',
                'success_key' => 'websiteStatus',
                'method'      => 'POST',
                // Suspend/activate is naturally idempotent.
                'retryable'   => true,
                'auth'        => self::AUTH_ADMIN_PASS,
            ],
            'change_package' => [
                'surface'     => self::SURFACE_REST,
                'path'        => 'changePackageAPI',
                'success_key' => 'changePackage',
                'method'      => 'POST',
                'retryable'   => true,
                'auth'        => self::AUTH_ADMIN_PASS,
            ],
            'list_packages' => [
                'surface'     => self::SURFACE_REST,
                'path'        => 'listPackage',
                // Returns a bare JSON list, so there is no status flag to read.
                'success_key' => '',
                'method'      => 'POST',
                'retryable'   => true,
                'auth'        => self::AUTH_ADMIN_PASS,
            ],
            'change_owner_password' => [
                'surface'     => self::SURFACE_REST,
                'path'        => 'changeUserPassAPI',
                'success_key' => 'changeStatus',
                'method'      => 'POST',
                'retryable'   => false,
                'auth'        => self::AUTH_ADMIN_PASS,
            ],
            'panel_version' => [
                'surface'     => self::SURFACE_REST,
                'path'        => 'cyberPanelVersion',
                'success_key' => 'getVersion',
                'method'      => 'POST',
                'retryable'   => true,
                // This endpoint reads `username`/`password`, not adminUser/adminPass.
                'auth'        => self::AUTH_NAMED_PASS,
            ],

            // ---- Cloud API (/cloudAPI/, controller dispatch) ---------------
            'get_website' => [
                'surface'     => self::SURFACE_CLOUD,
                'path'        => 'fetchWebsiteData',
                'success_key' => 'status',
                'method'      => 'POST',
                'retryable'   => true,
                'auth'        => self::AUTH_TOKEN,
            ],
            'list_websites' => [
                'surface'     => self::SURFACE_CLOUD,
                'path'        => 'fetchWebsites',
                'success_key' => 'listWebSiteStatus',
                'method'      => 'POST',
                'retryable'   => true,
                'auth'        => self::AUTH_TOKEN,
            ],
            'issue_ssl' => [
                'surface'     => self::SURFACE_CLOUD,
                'path'        => 'issueSSL',
                'success_key' => 'SSL',
                'method'      => 'POST',
                'retryable'   => true,
                'auth'        => self::AUTH_TOKEN,
            ],
            'create_database' => [
                'surface'     => self::SURFACE_CLOUD,
                'path'        => 'submitDBCreation',
                'success_key' => 'createDBStatus',
                'method'      => 'POST',
                'retryable'   => false,
                'auth'        => self::AUTH_TOKEN,
            ],
            'delete_database' => [
                'surface'     => self::SURFACE_CLOUD,
                'path'        => 'submitDatabaseDeletion',
                'success_key' => 'deleteStatus',
                'method'      => 'POST',
                'retryable'   => false,
                'auth'        => self::AUTH_TOKEN,
            ],
            'create_email' => [
                'surface'     => self::SURFACE_CLOUD,
                'path'        => 'submitEmailCreation',
                'success_key' => 'createEmailStatus',
                'method'      => 'POST',
                'retryable'   => false,
                'auth'        => self::AUTH_TOKEN,
            ],
            'delete_email' => [
                'surface'     => self::SURFACE_CLOUD,
                'path'        => 'submitEmailDeletion',
                'success_key' => 'deleteEmailStatus',
                'method'      => 'POST',
                'retryable'   => false,
                'auth'        => self::AUTH_TOKEN,
            ],
            'server_status' => [
                'surface'     => self::SURFACE_CLOUD,
                'path'        => 'systemStatus',
                'success_key' => 'status',
                'method'      => 'POST',
                'retryable'   => true,
                'auth'        => self::AUTH_TOKEN,
            ],
        ];
    }

    /**
     * Merges administrator overrides over the shipped defaults.
     *
     * The override JSON accepts either a plain string (path/controller only) or
     * a partial object, e.g.:
     *   {"create_website": "createWebsiteV2"}
     *   {"issue_ssl": {"path": "issueSSLCustom", "success_key": "sslStatus"}}
     *
     * @return array<string,array{surface:string,path:string,success_key:string,method:string,retryable:bool,auth:string}>
     */
    public static function all(): array
    {
        $defaults  = self::defaults();
        $overrides = SettingService::get('cyberpanel.endpoints', []);

        if (is_string($overrides)) {
            $decoded   = json_decode($overrides, true);
            $overrides = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($overrides)) {
            return $defaults;
        }

        foreach ($overrides as $action => $override) {
            if (!isset($defaults[$action])) {
                continue;
            }
            if (is_string($override) && $override !== '') {
                $defaults[$action]['path'] = $override;
                continue;
            }
            if (is_array($override)) {
                foreach (['surface', 'path', 'success_key', 'method', 'auth'] as $field) {
                    if (isset($override[$field]) && is_string($override[$field])) {
                        $defaults[$action][$field] = $override[$field];
                    }
                }
                if (isset($override['retryable'])) {
                    $defaults[$action]['retryable'] = (bool) $override['retryable'];
                }
            }
        }

        return $defaults;
    }

    /**
     * @return array{surface:string,path:string,success_key:string,method:string,retryable:bool,auth:string}|null
     */
    public static function get(string $action): ?array
    {
        return self::all()[$action] ?? null;
    }

    /** @return list<string> */
    public static function actionNames(): array
    {
        return array_keys(self::defaults());
    }
}
