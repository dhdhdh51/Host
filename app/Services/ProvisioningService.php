<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Encryption;
use App\Core\Logger;
use App\Repositories\OrderRepository;
use App\Repositories\ProductRepository;
use App\Repositories\ProvisioningRepository;
use App\Repositories\ServerRepository;
use App\Repositories\ServiceRepository;
use Modules\CyberPanel\ControlPanelInterface;
use Modules\CyberPanel\PanelFactory;
use Modules\CyberPanel\PanelResult;
use Throwable;

/**
 * Provisioning orchestration.
 *
 * Nothing here is called from the checkout request. A verified payment enqueues
 * a job; the worker (cron/provisioning.php) drains the queue. That separation is
 * what keeps checkout fast when CyberPanel is slow, and it is why a CyberPanel
 * outage never turns into a failed payment.
 *
 * Failure policy (spec section 49): the payment stays PAID, the service moves to
 * `provisioning`/`failed`, and the job is retried with backoff. The customer is
 * told activation is in progress; only staff see the technical error.
 */
final class ProvisioningService
{
    private Database $db;

    private ProvisioningRepository $jobs;

    private ServiceRepository $services;

    private ServerRepository $servers;

    private ProductRepository $products;

    private OrderRepository $orders;

    private PanelFactory $panels;

    private MailService $mailer;

    public function __construct(
        ?Database $db = null,
        ?ProvisioningRepository $jobs = null,
        ?ServiceRepository $services = null,
        ?ServerRepository $servers = null,
        ?ProductRepository $products = null,
        ?OrderRepository $orders = null,
        ?PanelFactory $panels = null,
        ?MailService $mailer = null
    ) {
        $this->db       = $db ?? Database::instance();
        $this->jobs     = $jobs ?? new ProvisioningRepository();
        $this->services = $services ?? new ServiceRepository();
        $this->servers  = $servers ?? new ServerRepository();
        $this->products = $products ?? new ProductRepository();
        $this->orders   = $orders ?? new OrderRepository();
        $this->panels   = $panels ?? new PanelFactory();
        $this->mailer   = $mailer ?? new MailService();
    }

    // =======================================================================
    // Enqueueing
    // =======================================================================

    /**
     * Queues creation jobs for every service on a paid order.
     *
     * Safe to call repeatedly: the idempotency key is derived from the service
     * id, so a duplicate payment webhook cannot create a second hosting account.
     *
     * @return list<int> job ids
     */
    public function enqueueForOrder(int $orderId): array
    {
        $order = $this->orders->find($orderId);
        if ($order === null) {
            return [];
        }

        if (!(bool) SettingService::get('provisioning.enabled', true)) {
            $this->orders->setProvisioningStatus($orderId, 'pending');
            AuditLogger::system(
                'provisioning.disabled',
                'provisioning',
                sprintf('Automatic provisioning is disabled; order %s needs manual setup', (string) $order['order_number']),
                'order',
                $orderId
            );

            return [];
        }

        $services = $this->db->select(
            'SELECT * FROM services WHERE order_id = ? AND status IN ("pending","failed") ORDER BY id',
            [$orderId]
        );

        $jobIds = [];
        foreach ($services as $service) {
            if ((string) $service['provisioning_status'] === 'not_required') {
                // Manual product: activate immediately, no panel call.
                $this->activateWithoutProvisioning($service);
                continue;
            }
            $jobIds[] = $this->enqueueCreate((int) $service['id']);
        }

        if ($jobIds !== []) {
            $this->orders->setProvisioningStatus($orderId, 'queued');
            $this->orders->setStatus($orderId, 'processing');
        }

        return array_values(array_filter($jobIds));
    }

    public function enqueueCreate(int $serviceId, int $priority = 3): int
    {
        $service = $this->services->find($serviceId);
        if ($service === null) {
            return 0;
        }

        $maxAttempts = max(1, (int) SettingService::get('provisioning.max_retries', 5));

        $jobId = $this->jobs->enqueue(
            'create:service:' . $serviceId,
            'create',
            $serviceId,
            $service['order_id'] === null ? null : (int) $service['order_id'],
            $service['server_id'] === null ? null : (int) $service['server_id'],
            ['domain' => (string) $service['domain']],
            $priority,
            $maxAttempts
        );

        $this->db->update(
            'services',
            ['provisioning_status' => 'queued', 'status' => 'provisioning'],
            'id = :sid AND status IN ("pending","failed")',
            ['sid' => $serviceId]
        );

        AuditLogger::service($serviceId, 'provisioning.queued', 'info', 'Hosting creation queued for automatic provisioning.');

        return $jobId;
    }

    /**
     * Queues a lifecycle action. `$reference` differentiates repeated actions
     * (e.g. suspend after invoice 120 vs invoice 155).
     */
    public function enqueueAction(string $action, int $serviceId, string $reference = '', int $priority = 4): int
    {
        $service = $this->services->find($serviceId);
        if ($service === null) {
            return 0;
        }

        $key = $action . ':service:' . $serviceId . ($reference !== '' ? ':' . $reference : ':' . gmdate('YmdHis'));

        return $this->jobs->enqueue(
            $key,
            $action,
            $serviceId,
            $service['order_id'] === null ? null : (int) $service['order_id'],
            $service['server_id'] === null ? null : (int) $service['server_id'],
            ['domain' => (string) $service['domain'], 'reference' => $reference],
            $priority,
            max(1, (int) SettingService::get('provisioning.max_retries', 5))
        );
    }

    // =======================================================================
    // Worker
    // =======================================================================

    /**
     * Processes up to $batchSize ready jobs.
     *
     * @return array{processed:int,succeeded:int,failed:int,messages:list<string>}
     */
    public function runQueue(int $batchSize = 10, string $workerId = ''): array
    {
        $workerId = $workerId !== '' ? $workerId : ('w' . substr(bin2hex(random_bytes(4)), 0, 8));
        $stats    = ['processed' => 0, 'succeeded' => 0, 'failed' => 0, 'messages' => []];

        // Recover anything a crashed worker left behind.
        $released = $this->jobs->releaseStale(20);
        if ($released > 0) {
            $stats['messages'][] = sprintf('Released %d stale job(s) from a previous run.', $released);
        }

        foreach ($this->jobs->readyJobs($batchSize) as $job) {
            $jobId = (int) $job['id'];

            if (!$this->jobs->claim($jobId, $workerId)) {
                continue; // another worker took it
            }

            $stats['processed']++;
            $fresh = $this->jobs->find($jobId);
            if ($fresh === null) {
                continue;
            }

            try {
                $result = $this->execute($fresh);
            } catch (Throwable $e) {
                Logger::error('Provisioning job threw', [
                    'job_id' => $jobId,
                    'action' => (string) $fresh['action'],
                    'error'  => $e->getMessage(),
                ]);
                $result = PanelResult::fail('Internal error while provisioning: ' . $e->getMessage(), [], [], true);
            }

            if ($result->success) {
                $this->jobs->complete($jobId, $result->data);
                $stats['succeeded']++;
                $stats['messages'][] = sprintf('#%d %s: %s', $jobId, (string) $fresh['action'], $result->shortMessage(120));
            } else {
                $backoff   = max(30, (int) SettingService::get('provisioning.retry_backoff_seconds', 300));
                $willRetry = $this->jobs->fail($jobId, $result->message, $backoff, $result->data);
                $stats['failed']++;
                $stats['messages'][] = sprintf(
                    '#%d %s failed (%s): %s',
                    $jobId,
                    (string) $fresh['action'],
                    $willRetry ? 'will retry' : 'given up',
                    $result->shortMessage(160)
                );

                $this->handleFailure($fresh, $result, $willRetry);
            }
        }

        return $stats;
    }

    /**
     * @param array<string,mixed> $job
     */
    public function execute(array $job): PanelResult
    {
        $action    = (string) $job['action'];
        $serviceId = (int) ($job['service_id'] ?? 0);

        if ($serviceId <= 0) {
            return PanelResult::fail('The job has no service attached; nothing to do.');
        }

        $service = $this->services->findDetailed($serviceId);
        if ($service === null) {
            return PanelResult::fail('The service was deleted before the job ran.');
        }

        return match ($action) {
            'create'         => $this->doCreate($service),
            'suspend'        => $this->doSuspend($service, (string) (($this->payload($job)['reason'] ?? 'Overdue invoice'))),
            'unsuspend'      => $this->doUnsuspend($service),
            'terminate'      => $this->doTerminate($service),
            'change_package' => $this->doChangePackage($service, (string) ($this->payload($job)['package'] ?? '')),
            'issue_ssl'      => $this->doIssueSsl($service),
            'sync'           => $this->doSync($service),
            default          => PanelResult::fail('Unsupported provisioning action: ' . $action),
        };
    }

    // =======================================================================
    // Actions
    // =======================================================================

    /**
     * @param array<string,mixed> $service
     */
    private function doCreate(array $service): PanelResult
    {
        $serviceId = (int) $service['id'];

        if ((string) $service['status'] === 'active' && (string) $service['provisioning_status'] === 'completed') {
            // Already done: a duplicated job must not create a second account.
            return PanelResult::ok('Service is already active; nothing to create.');
        }

        $domain = strtolower((string) $service['domain']);
        if (str_starts_with($domain, 'pending-')) {
            return PanelResult::fail('No domain has been set for this service. Set the domain, then retry provisioning.');
        }

        // ---- server selection ---------------------------------------------
        $server = $this->resolveServer($service);
        if ($server === null) {
            return PanelResult::fail(
                'No active CyberPanel server with free capacity is available. Add a server or raise its account limit, then retry.'
            );
        }

        // ---- package mapping ----------------------------------------------
        $package = $this->resolvePackage($service);
        if ($package === '') {
            return PanelResult::fail(
                'This product has no CyberPanel package mapped. Set the package name on the product, then retry.'
            );
        }

        $this->db->update(
            'services',
            [
                'server_id'           => (int) $server['id'],
                'provisioning_status' => 'processing',
                'status'              => 'provisioning',
                'cyberpanel_package'  => $package,
            ],
            'id = :sid',
            ['sid' => $serviceId]
        );

        // ---- credentials ---------------------------------------------------
        $username = (string) ($service['username'] ?? '');
        if ($username === '') {
            $username = $this->generateUsername($domain);
        }
        // Reuse the stored password on a retry so the customer is not shown a
        // password that differs from the one the panel ended up with.
        $password = Encryption::decrypt((string) ($service['password'] ?? '')) ?? '';
        if ($password === '') {
            $password = $this->generatePassword();
        }

        $customerEmail = (string) ($service['customer_email'] ?? '');
        if ($customerEmail === '' || filter_var($customerEmail, FILTER_VALIDATE_EMAIL) === false) {
            $customerEmail = (string) SettingService::get('branding.support_email', 'admin@' . $domain);
        }

        $panel = $this->panelFor($server, 'service', $serviceId);

        AuditLogger::service($serviceId, 'provisioning.start', 'info', sprintf(
            'Creating %s on %s with package %s.',
            $domain,
            (string) $server['name'],
            $package
        ));

        $result = $panel->createWebsite([
            'domain'         => $domain,
            'owner_email'    => $customerEmail,
            'owner_username' => $username,
            'owner_password' => $password,
            'package'        => $package,
            'php'            => (string) ($service['php_selection'] ?? SettingService::get('cyberpanel.default_php', 'PHP 8.2')),
        ]);

        if (!$result->success) {
            $this->db->update(
                'services',
                [
                    'provisioning_status' => 'failed',
                    'username'            => $username,
                    'password'            => Encryption::encrypt($password),
                    'last_error'          => $result->shortMessage(),
                    'last_api_sync_at'    => gmdate('Y-m-d H:i:s'),
                ],
                'id = :sid',
                ['sid' => $serviceId]
            );
            AuditLogger::service($serviceId, 'provisioning.failed', 'failed', $result->shortMessage());

            return $result;
        }

        // CyberPanel creates websites asynchronously, so confirm when we can.
        $verification = $this->verifyWebsite($panel, $domain);

        $this->db->update(
            'services',
            [
                'status'              => 'active',
                'provisioning_status' => 'completed',
                'username'            => $username,
                'password'            => Encryption::encrypt($password),
                'remote_website_id'   => $verification['website_id'],
                'creation_response'   => json_encode(
                    Logger::redact([
                        'message'      => $result->shortMessage(200),
                        'verified'     => $verification['verified'],
                        'verify_note'  => $verification['note'],
                        'package'      => $package,
                        'server'       => (string) $server['name'],
                        'created_at'   => gmdate('c'),
                    ]),
                    JSON_UNESCAPED_SLASHES
                ),
                'last_api_sync_at'    => gmdate('Y-m-d H:i:s'),
                'last_error'          => null,
                'registration_date'   => $service['registration_date'] ?? gmdate('Y-m-d'),
            ],
            'id = :sid',
            ['sid' => $serviceId]
        );

        $this->servers->refreshAccountCounts();
        AuditLogger::service($serviceId, 'provisioning.completed', 'success', sprintf(
            'Hosting created for %s on %s.%s',
            $domain,
            (string) $server['name'],
            $verification['verified'] ? ' Verified through the panel API.' : ''
        ));

        // ---- optional extras (never fail the job) --------------------------
        if ((bool) SettingService::get('provisioning.issue_ssl', true) && (int) ($service['ssl_included'] ?? 1) === 1) {
            $ssl = $panel->enableSSL($domain);
            AuditLogger::service(
                $serviceId,
                'provisioning.ssl',
                $ssl->success ? 'success' : 'info',
                $ssl->success
                    ? 'SSL issued for ' . $domain . '.'
                    : 'SSL could not be issued yet (usually DNS has not propagated): ' . $ssl->shortMessage(200)
            );
        }

        if ((bool) SettingService::get('provisioning.create_database', false)) {
            $this->createStarterDatabase($panel, $service, $domain, $username);
        }

        $this->markOrderComplete($service);
        $this->notifyActivated($serviceId);

        return PanelResult::ok('Hosting account created for ' . $domain . '.', [
            'domain'   => $domain,
            'username' => $username,
            'verified' => $verification['verified'],
        ]);
    }

    /**
     * @param array<string,mixed> $service
     */
    private function doSuspend(array $service, string $reason): PanelResult
    {
        $serviceId = (int) $service['id'];

        if ((string) $service['status'] === 'terminated') {
            return PanelResult::ok('Service is already terminated.');
        }
        if ((string) $service['status'] === 'suspended') {
            return PanelResult::ok('Service is already suspended.');
        }
        if ((string) $service['provisioning_status'] !== 'completed') {
            // Never provisioned: suspend locally only.
            $this->applySuspendedState($serviceId, $reason);

            return PanelResult::ok('Service marked suspended locally (it was never provisioned).');
        }

        $panel  = $this->panelForService($service);
        $result = $panel->suspendWebsite((string) $service['domain']);

        if (!$result->success) {
            AuditLogger::service($serviceId, 'suspend.failed', 'failed', $result->shortMessage());

            return $result;
        }

        $this->applySuspendedState($serviceId, $reason);
        AuditLogger::service($serviceId, 'suspend', 'success', 'Suspended on the server. Reason: ' . $reason);
        $this->notifySuspended($serviceId, $reason);

        return PanelResult::ok('Service suspended.');
    }

    /**
     * @param array<string,mixed> $service
     */
    private function doUnsuspend(array $service): PanelResult
    {
        $serviceId = (int) $service['id'];

        if ((string) $service['status'] === 'active') {
            return PanelResult::ok('Service is already active.');
        }
        if ((string) $service['status'] === 'terminated') {
            return PanelResult::fail('A terminated service cannot be reactivated; create a new order instead.');
        }
        if ((string) $service['provisioning_status'] !== 'completed') {
            $this->db->update(
                'services',
                ['status' => 'active', 'unsuspended_at' => gmdate('Y-m-d H:i:s'), 'suspend_reason' => null],
                'id = :sid',
                ['sid' => $serviceId]
            );

            return PanelResult::ok('Service marked active locally (it was never provisioned).');
        }

        $panel  = $this->panelForService($service);
        $result = $panel->unsuspendWebsite((string) $service['domain']);

        if (!$result->success) {
            AuditLogger::service($serviceId, 'unsuspend.failed', 'failed', $result->shortMessage());

            return $result;
        }

        $this->db->update(
            'services',
            [
                'status'           => 'active',
                'unsuspended_at'   => gmdate('Y-m-d H:i:s'),
                'suspend_reason'   => null,
                'suspended_at'     => null,
                'last_api_sync_at' => gmdate('Y-m-d H:i:s'),
            ],
            'id = :sid',
            ['sid' => $serviceId]
        );

        AuditLogger::service($serviceId, 'unsuspend', 'success', 'Reactivated on the server.');

        $this->mailer->sendToCustomer('service_unsuspended', (int) $service['user_id'], [
            'service_domain' => (string) $service['domain'],
            'service_url'    => url('/client/services/' . $serviceId),
        ], 3);

        NotificationService::push(
            (int) $service['user_id'],
            NotificationService::SERVICE_ACTIVATED,
            'Service reactivated',
            (string) $service['domain'] . ' is active again.',
            '/client/services/' . $serviceId
        );

        return PanelResult::ok('Service reactivated.');
    }

    /**
     * @param array<string,mixed> $service
     */
    private function doTerminate(array $service): PanelResult
    {
        $serviceId = (int) $service['id'];

        if ((string) $service['status'] === 'terminated') {
            return PanelResult::ok('Service is already terminated.');
        }

        if ((string) $service['provisioning_status'] !== 'completed') {
            $this->applyTerminatedState($serviceId);

            return PanelResult::ok('Service marked terminated locally (it was never provisioned).');
        }

        $panel  = $this->panelForService($service);
        $result = $panel->deleteWebsite((string) $service['domain']);

        if (!$result->success) {
            AuditLogger::service($serviceId, 'terminate.failed', 'failed', $result->shortMessage());

            // Deleting failed: falling back to suspension keeps the customer off
            // the server without silently pretending the data is gone.
            if ((bool) SettingService::get('provisioning.suspend_on_terminate_fallback', true)) {
                $suspend = $panel->suspendWebsite((string) $service['domain']);
                if ($suspend->success) {
                    $this->applySuspendedState($serviceId, 'Termination failed; suspended pending manual removal');
                    AuditLogger::service(
                        $serviceId,
                        'terminate.fallback',
                        'info',
                        'Termination failed, so the account was suspended instead. Manual removal required.'
                    );
                }
            }

            return $result;
        }

        $this->applyTerminatedState($serviceId);
        $this->servers->refreshAccountCounts();
        AuditLogger::service($serviceId, 'terminate', 'success', 'Hosting account deleted from the server.');

        $this->mailer->sendToCustomer('service_terminated', (int) $service['user_id'], [
            'service_domain' => (string) $service['domain'],
            'reason'         => (string) ($service['cancellation_reason'] ?? 'Account terminated'),
        ], 2);

        NotificationService::push(
            (int) $service['user_id'],
            NotificationService::SERVICE_TERMINATED,
            'Service terminated',
            (string) $service['domain'] . ' has been terminated.',
            '/client/services'
        );

        return PanelResult::ok('Service terminated.');
    }

    /**
     * @param array<string,mixed> $service
     */
    private function doChangePackage(array $service, string $package): PanelResult
    {
        if ($package === '') {
            return PanelResult::fail('No target package was supplied.');
        }
        if ((string) $service['provisioning_status'] !== 'completed') {
            $this->db->update('services', ['cyberpanel_package' => $package], 'id = :sid', ['sid' => (int) $service['id']]);

            return PanelResult::ok('Package recorded locally (the service is not provisioned yet).');
        }

        $panel  = $this->panelForService($service);
        $result = $panel->changePackage((string) $service['domain'], $package);

        if ($result->success) {
            $this->db->update(
                'services',
                ['cyberpanel_package' => $package, 'last_api_sync_at' => gmdate('Y-m-d H:i:s')],
                'id = :sid',
                ['sid' => (int) $service['id']]
            );
            AuditLogger::service((int) $service['id'], 'package.changed', 'success', 'Package changed to ' . $package . '.');
        } else {
            AuditLogger::service((int) $service['id'], 'package.failed', 'failed', $result->shortMessage());
        }

        return $result;
    }

    /**
     * @param array<string,mixed> $service
     */
    private function doIssueSsl(array $service): PanelResult
    {
        if ((string) $service['provisioning_status'] !== 'completed') {
            return PanelResult::fail('SSL can only be issued once hosting has been provisioned.');
        }

        $panel  = $this->panelForService($service);
        $result = $panel->enableSSL((string) $service['domain']);

        AuditLogger::service(
            (int) $service['id'],
            'ssl.issue',
            $result->success ? 'success' : 'failed',
            $result->shortMessage()
        );

        return $result;
    }

    /**
     * Reconciles our record with the panel's view of the account.
     *
     * @param array<string,mixed> $service
     */
    private function doSync(array $service): PanelResult
    {
        $serviceId = (int) $service['id'];
        $panel     = $this->panelForService($service);
        $result    = $panel->getWebsite((string) $service['domain']);

        $update = ['last_api_sync_at' => gmdate('Y-m-d H:i:s')];

        if (!$result->success) {
            $update['last_error'] = $result->shortMessage();
            $this->db->update('services', $update, 'id = :sid', ['sid' => $serviceId]);
            AuditLogger::service($serviceId, 'sync.failed', 'failed', $result->shortMessage());

            return $result;
        }

        // CyberPanel reports state as "Active"/"Suspended" (or 1/0 on some builds).
        $remoteState = strtolower((string) ($result->value('state') ?? $result->value('websiteState') ?? ''));
        $notes       = [];

        if ($remoteState !== '') {
            $remoteSuspended = str_contains($remoteState, 'suspend') || $remoteState === '0';
            $localSuspended  = (string) $service['status'] === 'suspended';

            if ($remoteSuspended && !$localSuspended) {
                $update['status']         = 'suspended';
                $update['suspended_at']   = gmdate('Y-m-d H:i:s');
                $update['suspend_reason'] = 'Suspended directly on the server';
                $notes[]                  = 'Panel reports the account as suspended; local status updated.';
            } elseif (!$remoteSuspended && $localSuspended) {
                $notes[] = 'Panel reports the account as active while billing has it suspended - review before reactivating.';
            }
        }

        $package = (string) ($result->value('package') ?? '');
        if ($package !== '' && $package !== (string) $service['cyberpanel_package']) {
            $update['cyberpanel_package'] = $package;
            $notes[]                      = 'Package on the server is ' . $package . '.';
        }

        $update['last_error'] = null;
        $this->db->update('services', $update, 'id = :sid', ['sid' => $serviceId]);

        $message = $notes === [] ? 'Service is in sync with the server.' : implode(' ', $notes);
        AuditLogger::service($serviceId, 'sync', 'success', $message);

        return PanelResult::ok($message, $result->data);
    }

    // =======================================================================
    // Helpers
    // =======================================================================

    /**
     * Confirms a website exists after creation, when the Cloud API token allows it.
     *
     * @return array{verified:bool,website_id:string|null,note:string}
     */
    private function verifyWebsite(ControlPanelInterface $panel, string $domain): array
    {
        try {
            $result = $panel->getWebsite($domain);
        } catch (Throwable $e) {
            return ['verified' => false, 'website_id' => null, 'note' => 'Verification call failed: ' . $e->getMessage()];
        }

        if (!$result->success) {
            return [
                'verified'   => false,
                'website_id' => null,
                'note'       => 'Creation was accepted but could not be verified: ' . $result->shortMessage(200),
            ];
        }

        $id = $result->value('id') ?? $result->value('websiteId') ?? $result->value('domain');

        return [
            'verified'   => true,
            'website_id' => $id === null ? null : substr((string) $id, 0, 64),
            'note'       => 'Verified via the panel API.',
        ];
    }

    /**
     * @param array<string,mixed> $service
     * @return array<string,mixed>|null
     */
    private function resolveServer(array $service): ?array
    {
        $serverId = $service['server_id'] === null ? 0 : (int) $service['server_id'];
        if ($serverId > 0) {
            $server = $this->servers->find($serverId);
            if ($server !== null && (string) $server['status'] === 'active') {
                return $server;
            }
        }

        $product   = $service['product_id'] === null ? null : $this->products->find((int) $service['product_id']);
        $preferred = $product !== null && $product['server_id'] !== null ? (int) $product['server_id'] : null;

        return $this->servers->selectForProvisioning($preferred);
    }

    /**
     * Package resolution order: the value pinned on the service (set at order
     * time), then the product mapping. Never a hardcoded default.
     *
     * @param array<string,mixed> $service
     */
    private function resolvePackage(array $service): string
    {
        $package = trim((string) ($service['cyberpanel_package'] ?? ''));
        if ($package !== '') {
            return $package;
        }

        $package = trim((string) ($service['product_package'] ?? ''));
        if ($package !== '') {
            return $package;
        }

        if ($service['product_id'] !== null) {
            $product = $this->products->find((int) $service['product_id']);
            if ($product !== null) {
                return trim((string) ($product['cyberpanel_package'] ?? ''));
            }
        }

        return '';
    }

    /**
     * @param array<string,mixed> $server
     */
    private function panelFor(array $server, string $contextType = '', int $contextId = 0): ControlPanelInterface
    {
        $panel = $this->panels->forServer($server);
        if ($contextType !== '' && $panel instanceof \Modules\CyberPanel\CyberPanelClient) {
            $panel->withContext($contextType, $contextId);
        }

        return $panel;
    }

    /**
     * @param array<string,mixed> $service
     */
    private function panelForService(array $service): ControlPanelInterface
    {
        $serverId = $service['server_id'] === null ? 0 : (int) $service['server_id'];
        $server   = $serverId > 0 ? $this->servers->find($serverId) : null;
        if ($server === null) {
            throw new \RuntimeException('The service is not attached to a server.');
        }

        return $this->panelFor($server, 'service', (int) $service['id']);
    }

    /**
     * CyberPanel website owners are separate panel accounts, so the username has
     * to be unique across the whole installation, not just per customer.
     */
    public function generateUsername(string $domain): string
    {
        $prefix = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) SettingService::get('provisioning.username_prefix', '')) ?? '');
        $stem   = strtolower((string) preg_replace('/[^a-z0-9]/i', '', explode('.', $domain)[0] ?? 'site'));
        if ($stem === '') {
            $stem = 'site';
        }
        $stem = substr($stem, 0, 12);
        if (!preg_match('/^[a-z]/', $prefix . $stem)) {
            $stem = 'h' . $stem;
        }

        for ($attempt = 0; $attempt < 25; $attempt++) {
            $candidate = substr($prefix . $stem . random_int(1000, 9999), 0, 30);
            $taken     = (int) $this->db->scalar('SELECT COUNT(*) FROM services WHERE username = ?', [$candidate]);
            if ($taken === 0) {
                return $candidate;
            }
        }

        return substr($prefix . $stem . bin2hex(random_bytes(4)), 0, 30);
    }

    /**
     * Panel password: strong, and deliberately free of characters that break
     * shell quoting on the CyberPanel side.
     */
    public function generatePassword(int $length = 20): string
    {
        $alphabet = 'abcdefghijkmnopqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $symbols  = '@#%*+=?-';
        $password = '';
        for ($i = 0; $i < $length - 3; $i++) {
            $password .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        $password .= strtoupper($alphabet[random_int(0, 25)]);
        $password .= (string) random_int(0, 9);
        $password .= $symbols[random_int(0, strlen($symbols) - 1)];

        return str_shuffle($password);
    }

    /**
     * @param array<string,mixed> $service
     */
    private function createStarterDatabase(
        ControlPanelInterface $panel,
        array $service,
        string $domain,
        string $webUsername
    ): void {
        $suffix   = substr(bin2hex(random_bytes(2)), 0, 4);
        $dbName   = substr($webUsername . '_db' . $suffix, 0, 30);
        $dbUser   = substr($webUsername . '_u' . $suffix, 0, 30);
        $dbPass   = $this->generatePassword(18);

        $result = $panel->createDatabase([
            'domain'      => $domain,
            'db_name'     => $dbName,
            'db_user'     => $dbUser,
            'db_password' => $dbPass,
            'web_username' => $webUsername,
        ]);

        AuditLogger::service(
            (int) $service['id'],
            'database.create',
            $result->success ? 'success' : 'failed',
            $result->success
                ? 'Starter database ' . $dbName . ' created (credentials are available in the control panel).'
                : 'Starter database could not be created: ' . $result->shortMessage(200)
        );
    }

    /**
     * @param array<string,mixed> $service
     */
    private function activateWithoutProvisioning(array $service): void
    {
        $this->db->update(
            'services',
            ['status' => 'active', 'provisioning_status' => 'not_required'],
            'id = :sid',
            ['sid' => (int) $service['id']]
        );
        AuditLogger::service(
            (int) $service['id'],
            'activated.manual',
            'info',
            'Product is flagged for manual setup, so the service was activated without a panel call.'
        );
        $this->markOrderComplete($service);
        $this->notifyActivated((int) $service['id']);
    }

    private function applySuspendedState(int $serviceId, string $reason): void
    {
        $this->db->update(
            'services',
            [
                'status'           => 'suspended',
                'suspended_at'     => gmdate('Y-m-d H:i:s'),
                'suspend_reason'   => substr($reason, 0, 255),
                'last_api_sync_at' => gmdate('Y-m-d H:i:s'),
            ],
            'id = :sid',
            ['sid' => $serviceId]
        );
    }

    private function applyTerminatedState(int $serviceId): void
    {
        $this->db->update(
            'services',
            [
                'status'              => 'terminated',
                'terminated_at'       => gmdate('Y-m-d H:i:s'),
                'auto_renew'          => 0,
                'provisioning_status' => 'completed',
                'last_api_sync_at'    => gmdate('Y-m-d H:i:s'),
            ],
            'id = :sid',
            ['sid' => $serviceId]
        );
    }

    /**
     * Marks the order active once every one of its services is out of the
     * pending/provisioning states.
     *
     * @param array<string,mixed> $service
     */
    private function markOrderComplete(array $service): void
    {
        $orderId = $service['order_id'] === null ? 0 : (int) $service['order_id'];
        if ($orderId <= 0) {
            return;
        }

        $pending = (int) $this->db->scalar(
            'SELECT COUNT(*) FROM services WHERE order_id = ? AND status IN ("pending","provisioning")',
            [$orderId]
        );
        if ($pending > 0) {
            return;
        }

        $failed = (int) $this->db->scalar(
            'SELECT COUNT(*) FROM services WHERE order_id = ? AND (status = "failed" OR provisioning_status = "failed")',
            [$orderId]
        );

        $this->db->update(
            'orders',
            [
                'status'              => $failed > 0 ? 'processing' : 'active',
                'provisioning_status' => $failed > 0 ? 'failed' : 'completed',
            ],
            'id = :oid',
            ['oid' => $orderId]
        );
    }

    private function notifyActivated(int $serviceId): void
    {
        $service = $this->services->findDetailed($serviceId);
        if ($service === null) {
            return;
        }

        $nameservers = array_values(array_filter([
            (string) ($service['nameserver1'] ?? ''),
            (string) ($service['nameserver2'] ?? ''),
            (string) ($service['nameserver3'] ?? ''),
            (string) ($service['nameserver4'] ?? ''),
        ]));
        if ($nameservers === []) {
            $nameservers = [(string) ($service['server_ip'] ?? '')];
        }

        $panelUrl = trim((string) ($service['panel_url'] ?? ''));
        if ($panelUrl === '') {
            $host     = (string) ($service['server_hostname'] ?? $service['server_ip'] ?? '');
            $panelUrl = $host !== '' ? 'https://' . $host . ':8090' : '';
        }

        // Passwords are never emailed: the client area reveals them on demand.
        $this->mailer->sendToCustomer('service_activated', (int) $service['user_id'], [
            'service_domain' => (string) $service['domain'],
            'plan_name'      => (string) ($service['product_name'] ?? 'Hosting'),
            'username'       => (string) ($service['username'] ?? ''),
            'panel_url'      => $panelUrl,
            'nameservers'    => implode(', ', array_filter($nameservers)),
            'service_url'    => url('/client/services/' . $serviceId),
            'next_due_date'  => format_date((string) ($service['next_due_date'] ?? '')),
        ], 2);

        NotificationService::push(
            (int) $service['user_id'],
            NotificationService::SERVICE_ACTIVATED,
            'Hosting is live for ' . (string) $service['domain'],
            'Your control panel details are ready in the client area.',
            '/client/services/' . $serviceId
        );
    }

    private function notifySuspended(int $serviceId, string $reason): void
    {
        $service = $this->services->findDetailed($serviceId);
        if ($service === null) {
            return;
        }

        $terminateDays = (int) SettingService::get('automation.terminate_days', 15);
        $invoice       = $this->db->selectOne(
            'SELECT i.id, i.invoice_number FROM invoices i
             INNER JOIN invoice_items ii ON ii.invoice_id = i.id
             WHERE ii.service_id = ? AND i.status IN ("unpaid","overdue","partially_paid")
             ORDER BY i.due_date LIMIT 1',
            [$serviceId]
        );

        $this->mailer->sendToCustomer('service_suspended', (int) $service['user_id'], [
            'service_domain' => (string) $service['domain'],
            'reason'         => $reason,
            'invoice_url'    => $invoice !== null ? url('/client/invoices/' . (int) $invoice['id']) : url('/client/invoices'),
            'terminate_date' => format_date(gmdate('Y-m-d', strtotime('+' . $terminateDays . ' days') ?: time())),
        ], 2);

        NotificationService::push(
            (int) $service['user_id'],
            NotificationService::SERVICE_SUSPENDED,
            'Service suspended: ' . (string) $service['domain'],
            $reason,
            '/client/services/' . $serviceId
        );
    }

    /**
     * Applies the "payment stays paid" failure policy and alerts staff once the
     * queue has given up.
     *
     * @param array<string,mixed> $job
     */
    private function handleFailure(array $job, PanelResult $result, bool $willRetry): void
    {
        $serviceId = (int) ($job['service_id'] ?? 0);
        if ($serviceId <= 0) {
            return;
        }

        if ((string) $job['action'] === 'create') {
            $this->db->update(
                'services',
                [
                    'provisioning_status' => $willRetry ? 'queued' : 'failed',
                    'status'              => $willRetry ? 'provisioning' : 'failed',
                    'last_error'          => $result->shortMessage(),
                ],
                'id = :sid',
                ['sid' => $serviceId]
            );

            if ($job['order_id'] !== null) {
                $this->db->update(
                    'orders',
                    ['provisioning_status' => $willRetry ? 'queued' : 'failed'],
                    'id = :oid',
                    ['oid' => (int) $job['order_id']]
                );
            }
        }

        if ($willRetry) {
            return;
        }

        AuditLogger::system(
            'provisioning.gave_up',
            'provisioning',
            sprintf(
                'Provisioning job #%d (%s) failed permanently: %s',
                (int) $job['id'],
                (string) $job['action'],
                $result->shortMessage(300)
            ),
            'service',
            $serviceId
        );

        if (!(bool) SettingService::get('provisioning.notify_admin_on_failure', true)) {
            return;
        }

        $service = $this->services->findDetailed($serviceId);
        if ($service === null) {
            return;
        }

        $this->mailer->sendToAdmin('admin_provisioning_failed', [
            'service_domain' => (string) $service['domain'],
            'customer_name'  => trim(((string) $service['first_name']) . ' ' . ((string) $service['last_name'])),
            'server_name'    => (string) ($service['server_name'] ?? 'unassigned'),
            'error'          => $result->shortMessage(400),
            'attempts'       => (string) (int) $job['attempts'],
            'admin_url'      => url('/admin/provisioning'),
        ], 1);
    }

    /**
     * @param array<string,mixed> $job
     * @return array<string,mixed>
     */
    private function payload(array $job): array
    {
        $payload = $job['payload'] ?? null;
        if (is_string($payload) && $payload !== '') {
            $decoded = json_decode($payload, true);

            return is_array($decoded) ? $decoded : [];
        }

        return is_array($payload) ? $payload : [];
    }
}
