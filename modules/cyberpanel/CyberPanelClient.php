<?php

declare(strict_types=1);

namespace Modules\CyberPanel;

use App\Core\Database;
use App\Core\Logger;
use App\Services\SettingService;

/**
 * CyberPanel API client.
 *
 * Responsibilities kept deliberately narrow: build the request, send it, parse
 * the reply, log a sanitised record, and hand back a PanelResult. It contains
 * no billing logic and never decides what a failure means for a service - that
 * belongs to ProvisioningService.
 *
 * Design notes
 * ------------
 * * CyberPanel answers HTTP 200 even for logical failures and puts the outcome
 *   in a body flag (`createWebSiteStatus`, `websiteStatus`, ...), so success is
 *   determined from the body, not the status code.
 * * Website creation on CyberPanel is asynchronous: a successful reply means
 *   "accepted and started", which is why ProvisioningService verifies the
 *   website afterwards instead of trusting the immediate answer alone.
 * * Credentials are injected, never read from the database here, and are
 *   stripped from every log line by Logger::redact() plus the explicit
 *   sanitise() below.
 */
final class CyberPanelClient implements ControlPanelInterface
{
    /** Body keys that must never be written to api_logs. */
    private const SECRET_KEYS = [
        'adminPass', 'password', 'ownerPassword', 'dbPassword', 'passwordByPass',
        'token', 'Authorization', 'apiToken', 'newPassword',
    ];

    /** @var array<string,mixed> */
    private array $server;

    private string $adminUser;

    private string $adminPass;

    private string $apiToken;

    private int $timeout;

    private int $retries;

    private bool $verifySsl;

    private ?int $relatedId = null;

    private ?string $relatedType = null;

    /**
     * @param array<string,mixed>                                        $server      row from `servers`
     * @param array{username:string,password:string,token:string}        $credentials decrypted credentials
     */
    public function __construct(array $server, array $credentials)
    {
        $this->server    = $server;
        $this->adminUser = $credentials['username'] !== '' ? $credentials['username'] : (string) ($server['api_username'] ?? 'admin');
        $this->adminPass = $credentials['password'];
        $this->apiToken  = $credentials['token'];

        $this->timeout   = max(5, (int) SettingService::get('cyberpanel.api_timeout', 45));
        $this->retries   = max(0, min(5, (int) SettingService::get('cyberpanel.api_retries', 2)));
        $this->verifySsl = (int) ($server['verify_ssl'] ?? 0) === 1
            || (bool) SettingService::get('cyberpanel.verify_ssl', false);
    }

    /**
     * Tags subsequent API log rows with the service/order they belong to, so an
     * operator can trace exactly which calls a provisioning job made.
     */
    public function withContext(string $type, int $id): self
    {
        $this->relatedType = $type;
        $this->relatedId   = $id;

        return $this;
    }

    // -----------------------------------------------------------------------
    // ControlPanelInterface
    // -----------------------------------------------------------------------

    public function testConnection(): PanelResult
    {
        if ($this->adminPass === '' && $this->apiToken === '') {
            return PanelResult::fail('No API credentials are stored for this server. Add the CyberPanel admin password or API token.');
        }

        if ($this->adminPass !== '') {
            $result = $this->call('verify_connection', []);
            if ($result->success) {
                $version = $this->call('panel_version', []);
                if ($version->success) {
                    return PanelResult::ok(
                        sprintf(
                            'Connected to CyberPanel %s (build %s).',
                            (string) $version->value('currentVersion', 'unknown'),
                            (string) $version->value('build', '?')
                        ),
                        $version->data,
                        $version->meta
                    );
                }

                return PanelResult::ok('Credentials verified. CyberPanel accepted the connection.', $result->data, $result->meta);
            }

            // Fall through to the token check when only a token is usable.
            if ($this->apiToken === '') {
                return $result;
            }
        }

        // Token-only servers: exercise the Cloud API instead.
        $cloud = $this->call('list_websites', ['page' => 1]);
        if ($cloud->success) {
            return PanelResult::ok('Connected using the CyberPanel API token (Cloud API).', $cloud->data, $cloud->meta);
        }

        return $cloud;
    }

    public function createWebsite(array $params): PanelResult
    {
        $payload = [
            'domainName'    => strtolower(trim($params['domain'])),
            'ownerEmail'    => $params['owner_email'],
            'websiteOwner'  => $params['owner_username'],
            'ownerPassword' => $params['owner_password'],
            'packageName'   => $params['package'],
            'phpSelection'  => $params['php'] ?? (string) SettingService::get('cyberpanel.default_php', 'PHP 8.2'),
            'websitesLimit' => (int) ($params['websites_limit'] ?? SettingService::get('cyberpanel.websites_limit', 1)),
            'acl'           => $params['acl'] ?? (string) SettingService::get('cyberpanel.default_acl', 'user'),
        ];

        $result = $this->call('create_website', $payload);

        // CyberPanel reports an existing domain through `existsStatus`.
        if (!$result->success && (int) $result->value('existsStatus', 0) === 1) {
            return PanelResult::fail(
                'CyberPanel reports this domain already exists on the server.',
                $result->data,
                $result->meta
            );
        }

        return $result;
    }

    public function deleteWebsite(string $domain): PanelResult
    {
        return $this->call('delete_website', ['domainName' => strtolower(trim($domain))]);
    }

    public function suspendWebsite(string $domain): PanelResult
    {
        return $this->call('website_status', [
            'websiteName' => strtolower(trim($domain)),
            'state'       => 'Suspend',
        ]);
    }

    public function unsuspendWebsite(string $domain): PanelResult
    {
        return $this->call('website_status', [
            'websiteName' => strtolower(trim($domain)),
            'state'       => 'Activate',
        ]);
    }

    public function changePackage(string $domain, string $package): PanelResult
    {
        return $this->call('change_package', [
            'websiteName' => strtolower(trim($domain)),
            'packageName' => $package,
        ]);
    }

    public function createDatabase(array $params): PanelResult
    {
        return $this->call('create_database', [
            'databaseWebsite' => strtolower(trim($params['domain'])),
            'dbName'          => $params['db_name'],
            'dbUsername'      => $params['db_user'],
            'dbPassword'      => $params['db_password'],
            'webUserName'     => $params['web_username'],
        ]);
    }

    public function deleteDatabase(string $dbName): PanelResult
    {
        return $this->call('delete_database', ['dbName' => $dbName]);
    }

    public function createEmail(array $params): PanelResult
    {
        return $this->call('create_email', [
            'domain'         => strtolower(trim($params['domain'])),
            'username'       => strtolower($params['username']),
            'passwordByPass' => $params['password'],
        ]);
    }

    public function deleteEmail(string $email): PanelResult
    {
        return $this->call('delete_email', ['email' => strtolower(trim($email))]);
    }

    public function enableSSL(string $domain): PanelResult
    {
        return $this->call('issue_ssl', ['virtualHost' => strtolower(trim($domain))]);
    }

    public function getWebsite(string $domain): PanelResult
    {
        return $this->call('get_website', ['domainName' => strtolower(trim($domain))]);
    }

    public function listWebsites(int $page = 1): PanelResult
    {
        $result = $this->call('list_websites', ['page' => max(1, $page)]);
        if (!$result->success) {
            return $result;
        }

        // CyberPanel returns `data` as a JSON encoded string inside the JSON body.
        $websites = $result->value('data');
        if (is_string($websites)) {
            $decoded  = json_decode($websites, true);
            $websites = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($websites)) {
            $websites = [];
        }

        return PanelResult::ok($result->message, ['websites' => $websites] + $result->data, $result->meta);
    }

    public function getServerStatus(): PanelResult
    {
        if ($this->apiToken === '') {
            // Without a token the Cloud API is unavailable; fall back to a
            // credential check so the admin panel still shows online/offline.
            return $this->call('verify_connection', []);
        }

        return $this->call('server_status', []);
    }

    public function listPackages(): PanelResult
    {
        $result = $this->call('list_packages', []);
        if (!$result->success) {
            return $result;
        }

        $packages = [];
        // listPackage answers with a bare JSON list of package names.
        foreach ($result->data as $key => $value) {
            if (is_int($key) && is_string($value)) {
                $packages[] = $value;
            }
        }
        if ($packages === [] && is_array($result->value('packages'))) {
            /** @var list<mixed> $raw */
            $raw = $result->value('packages');
            foreach ($raw as $value) {
                if (is_string($value)) {
                    $packages[] = $value;
                }
            }
        }

        return PanelResult::ok('Packages retrieved.', ['packages' => $packages], $result->meta);
    }

    public function changeOwnerPassword(string $ownerUsername, string $newPassword): PanelResult
    {
        return $this->call('change_owner_password', [
            'websiteOwner'  => $ownerUsername,
            'ownerPassword' => $newPassword,
        ]);
    }

    public function panelUrl(): string
    {
        $configured = trim((string) ($this->server['panel_url'] ?? ''));
        if ($configured !== '') {
            return rtrim($configured, '/');
        }

        return $this->baseUrl();
    }

    // -----------------------------------------------------------------------
    // Transport
    // -----------------------------------------------------------------------

    /**
     * @param array<string,mixed> $data
     */
    public function call(string $action, array $data): PanelResult
    {
        $spec = Endpoints::get($action);
        if ($spec === null) {
            return PanelResult::fail('Unknown CyberPanel action: ' . $action);
        }

        $attempts = $spec['retryable'] ? $this->retries + 1 : 1;
        $last     = null;

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            $last = $this->send($action, $spec, $data, $attempt);
            if ($last->success || !$last->retryable) {
                return $last;
            }
            if ($attempt < $attempts) {
                // Short linear backoff; the provisioning queue handles long waits.
                usleep(400000 * $attempt);
            }
        }

        return $last ?? PanelResult::fail('The CyberPanel request could not be completed.');
    }

    /**
     * @param array{surface:string,path:string,success_key:string,method:string,retryable:bool,auth:string} $spec
     * @param array<string,mixed>                                                                          $data
     */
    private function send(string $action, array $spec, array $data, int $attempt): PanelResult
    {
        $body    = $this->buildBody($spec, $data);
        $url     = $this->buildUrl($spec);
        $headers = ['Content-Type: application/json', 'Accept: application/json'];

        if ($spec['auth'] === Endpoints::AUTH_TOKEN) {
            if ($this->apiToken === '') {
                return PanelResult::fail(
                    'This action needs a CyberPanel API token. Add it under Admin -> Servers -> edit server.'
                );
            }
            // CyberPanel stores the token already prefixed ("Basic cp_api_v1_..."),
            // and normalises "Basic "/"Bearer " prefixes on its side, so the
            // stored value is sent verbatim.
            $headers[] = 'Authorization: ' . $this->apiToken;
        }

        $started = microtime(true);
        $curl    = curl_init();
        curl_setopt_array($curl, [
            CURLOPT_URL            => $url,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => (string) json_encode($body, JSON_UNESCAPED_SLASHES),
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => min(15, $this->timeout),
            CURLOPT_SSL_VERIFYPEER => $this->verifySsl,
            CURLOPT_SSL_VERIFYHOST => $this->verifySsl ? 2 : 0,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_USERAGENT      => 'HostFlow/1.0 (+CyberPanel provisioning)',
        ]);

        $raw        = curl_exec($curl);
        $httpStatus = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $curlError  = curl_error($curl);
        $curlErrNo  = curl_errno($curl);
        curl_close($curl);

        $durationMs = (int) round((microtime(true) - $started) * 1000);
        $meta        = [
            'action'   => $action,
            'endpoint' => $spec['surface'] . ':' . $spec['path'],
            'http'     => $httpStatus,
            'ms'       => $durationMs,
            'attempt'  => $attempt,
        ];

        // ---- transport failure --------------------------------------------
        if ($raw === false || $curlErrNo !== 0) {
            $friendly = $this->friendlyTransportError($curlErrNo, $curlError);
            $this->logCall($action, $spec, $body, null, $httpStatus, false, $durationMs, $friendly);

            return PanelResult::fail($friendly, [], $meta, true);
        }

        $rawString = (string) $raw;

        // ---- HTTP level failure -------------------------------------------
        if ($httpStatus >= 500 || $httpStatus === 0) {
            $message = sprintf('CyberPanel returned HTTP %d for %s.', $httpStatus, $spec['path']);
            $this->logCall($action, $spec, $body, $rawString, $httpStatus, false, $durationMs, $message);

            return PanelResult::fail($message, [], $meta, true);
        }

        $parsed = json_decode($rawString, true);
        if (!is_array($parsed)) {
            $message = $httpStatus === 404
                ? sprintf(
                    'CyberPanel has no endpoint at %s (HTTP 404). Check the API paths under Admin -> Settings -> CyberPanel.',
                    $spec['path']
                )
                : 'CyberPanel returned a response that was not JSON. The API may be disabled for this user.';
            $this->logCall($action, $spec, $body, $rawString, $httpStatus, false, $durationMs, $message);

            return PanelResult::fail($message, [], $meta, $httpStatus >= 500);
        }

        // ---- logical outcome ----------------------------------------------
        $success = $this->isSuccessful($spec['success_key'], $parsed);
        $message = $this->extractMessage($parsed, $success);

        $this->logCall($action, $spec, $body, $rawString, $httpStatus, $success, $durationMs, $success ? null : $message);

        if ($success) {
            return PanelResult::ok($message, $parsed, $meta);
        }

        // 401/403 or an auth message means retrying will not help.
        $retryable = $httpStatus !== 401 && $httpStatus !== 403 && !$this->looksLikeAuthFailure($message);

        return PanelResult::fail($message, $parsed, $meta, $retryable);
    }

    /**
     * @param array{surface:string,path:string,success_key:string,method:string,retryable:bool,auth:string} $spec
     * @param array<string,mixed>                                                                          $data
     * @return array<string,mixed>
     */
    private function buildBody(array $spec, array $data): array
    {
        $body = $data;

        if ($spec['surface'] === Endpoints::SURFACE_CLOUD) {
            // The Cloud API dispatches on `controller` and requires the admin user name.
            $body['controller']     = $spec['path'];
            $body['serverUserName'] = $this->adminUser !== '' ? $this->adminUser : 'admin';

            return $body;
        }

        if ($spec['auth'] === Endpoints::AUTH_NAMED_PASS) {
            $body['username'] = $this->adminUser;
            $body['password'] = $this->adminPass;

            return $body;
        }

        $body['adminUser'] = $this->adminUser;
        $body['adminPass'] = $this->adminPass;

        return $body;
    }

    /**
     * @param array{surface:string,path:string,success_key:string,method:string,retryable:bool,auth:string} $spec
     */
    private function buildUrl(array $spec): string
    {
        $base = $this->baseUrl();

        if ($spec['surface'] === Endpoints::SURFACE_CLOUD) {
            $cloudPath = (string) SettingService::get('cyberpanel.cloud_path', '/cloudAPI/');

            return $base . '/' . trim($cloudPath, '/') . '/';
        }

        $restPath = (string) SettingService::get('cyberpanel.rest_path', '/api');

        return $base . '/' . trim($restPath, '/') . '/' . ltrim($spec['path'], '/');
    }

    private function baseUrl(): string
    {
        $endpoint = trim((string) ($this->server['api_endpoint'] ?? ''));
        if ($endpoint !== '') {
            return rtrim($endpoint, '/');
        }

        $scheme = ((int) ($this->server['ssl_enabled'] ?? 1) === 1) ? 'https' : 'http';
        $host   = trim((string) ($this->server['hostname'] ?? ''));
        if ($host === '') {
            $host = trim((string) ($this->server['ip_address'] ?? ''));
        }
        $port = (int) ($this->server['port'] ?? 8090);

        return sprintf('%s://%s:%d', $scheme, $host, $port);
    }

    /**
     * @param array<string,mixed> $parsed
     */
    private function isSuccessful(string $successKey, array $parsed): bool
    {
        if ($successKey === '') {
            // Endpoints that answer with a bare list (listPackage) have no flag;
            // an explicit `status: 0` is still treated as a failure.
            return !isset($parsed['status']) || (int) $parsed['status'] === 1 || $parsed['status'] === '1';
        }

        if (array_key_exists($successKey, $parsed)) {
            $value = $parsed[$successKey];

            return $value === 1 || $value === '1' || $value === true;
        }

        // Some builds only return the generic `status` flag.
        if (array_key_exists('status', $parsed)) {
            return (int) $parsed['status'] === 1;
        }

        return false;
    }

    /**
     * @param array<string,mixed> $parsed
     */
    private function extractMessage(array $parsed, bool $success): string
    {
        $raw = $parsed['error_message'] ?? ($parsed['message'] ?? null);
        $raw = is_string($raw) ? trim($raw) : '';

        if ($success) {
            return ($raw === '' || strcasecmp($raw, 'none') === 0) ? 'OK' : $raw;
        }

        if ($raw === '' || strcasecmp($raw, 'none') === 0) {
            return 'CyberPanel rejected the request without giving a reason. Check the CyberPanel logs on the server.';
        }

        return $this->humanise($raw);
    }

    /**
     * Turns CyberPanel's raw errors into something an operator can act on while
     * keeping the original text for context.
     */
    private function humanise(string $message): string
    {
        $lower = strtolower($message);

        if (str_contains($lower, 'could not authorize access to api')) {
            return 'CyberPanel refused the credentials. Confirm the admin password and that API access is enabled '
                . 'for this user (CyberPanel -> Users -> API Access). Original message: ' . $message;
        }
        if (str_contains($lower, 'matching query does not exist')) {
            return 'CyberPanel could not find the referenced record (website, package or user). Original message: ' . $message;
        }
        if (str_contains($lower, 'package') && str_contains($lower, 'does not exist')) {
            return 'The mapped CyberPanel package does not exist on this server. Create it in CyberPanel or correct the '
                . 'package name on the product. Original message: ' . $message;
        }
        if (str_contains($lower, 'invalid domain')) {
            return 'CyberPanel rejected the domain name as invalid. Original message: ' . $message;
        }
        if (str_contains($lower, 'maximum websites limit')) {
            return 'The CyberPanel account has reached its website limit. Raise the limit for the API user or use another server. '
                . 'Original message: ' . $message;
        }
        if (str_contains($lower, 'two-factor')) {
            return 'CyberPanel requires a two-factor code for this API user. Disable 2FA for the API account or use token auth. '
                . 'Original message: ' . $message;
        }

        return $message;
    }

    private function looksLikeAuthFailure(string $message): bool
    {
        $lower = strtolower($message);

        return str_contains($lower, 'authorize')
            || str_contains($lower, 'credential')
            || str_contains($lower, 'two-factor')
            || str_contains($lower, 'invalid login');
    }

    private function friendlyTransportError(int $errNo, string $error): string
    {
        return match ($errNo) {
            CURLE_OPERATION_TIMEDOUT => sprintf(
                'CyberPanel did not respond within %d seconds. The job will be retried automatically.',
                $this->timeout
            ),
            CURLE_COULDNT_CONNECT, CURLE_COULDNT_RESOLVE_HOST => sprintf(
                'Could not reach the CyberPanel API at %s. Check the hostname, port %d and any firewall rules.',
                $this->baseUrl(),
                (int) ($this->server['port'] ?? 8090)
            ),
            CURLE_SSL_CACERT, CURLE_SSL_PEER_CERTIFICATE, CURLE_SSL_CONNECT_ERROR => 'The CyberPanel TLS certificate could not be '
                . 'verified. CyberPanel ships a self-signed certificate on port 8090 - turn off certificate verification for this '
                . 'server, or install a trusted certificate.',
            default => 'The connection to CyberPanel failed: ' . ($error !== '' ? $error : 'unknown transport error'),
        };
    }

    // -----------------------------------------------------------------------
    // Logging
    // -----------------------------------------------------------------------

    /**
     * Writes an api_logs row. Request and response are sanitised and truncated:
     * no passwords, no tokens, no full credential dumps.
     *
     * @param array{surface:string,path:string,success_key:string,method:string,retryable:bool,auth:string} $spec
     * @param array<string,mixed>                                                                          $body
     */
    private function logCall(
        string $action,
        array $spec,
        array $body,
        ?string $rawResponse,
        int $httpStatus,
        bool $success,
        int $durationMs,
        ?string $error
    ): void {
        try {
            Database::instance()->insert('api_logs', [
                'service'          => 'cyberpanel',
                'server_id'        => (int) ($this->server['id'] ?? 0) ?: null,
                'endpoint'         => substr($action . ' (' . $spec['surface'] . ':' . $spec['path'] . ')', 0, 120),
                'method'           => $spec['method'],
                'http_status'      => $httpStatus > 0 ? $httpStatus : null,
                'success'          => $success ? 1 : 0,
                'execution_ms'     => $durationMs,
                'request_summary'  => $this->sanitise($body),
                'response_summary' => $rawResponse === null ? null : $this->truncateResponse($rawResponse),
                'error'            => $error === null ? null : substr($error, 0, 500),
                'related_type'     => $this->relatedType,
                'related_id'       => $this->relatedId,
            ]);
        } catch (\Throwable $e) {
            Logger::error('Failed to write API log', ['error' => $e->getMessage(), 'action' => $action]);
        }

        Logger::debug('CyberPanel call', [
            'action'  => $action,
            'success' => $success,
            'http'    => $httpStatus,
            'ms'      => $durationMs,
        ]);
    }

    /**
     * @param array<string,mixed> $body
     */
    private function sanitise(array $body): string
    {
        foreach (array_keys($body) as $key) {
            if (in_array((string) $key, self::SECRET_KEYS, true)) {
                $body[$key] = '[redacted]';
            }
        }
        // Second pass catches anything password-ish added later.
        $body = Logger::redact($body);

        return substr((string) json_encode($body, JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR), 0, 2000);
    }

    private function truncateResponse(string $response): string
    {
        $decoded = json_decode($response, true);
        if (is_array($decoded)) {
            $decoded = Logger::redact($decoded);

            return substr((string) json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR), 0, 4000);
        }

        return substr(strip_tags($response), 0, 1000);
    }
}
