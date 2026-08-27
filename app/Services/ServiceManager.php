<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Encryption;
use App\Repositories\ProvisioningRepository;
use App\Repositories\ServerRepository;
use App\Repositories\ServiceRepository;
use Modules\CyberPanel\PanelFactory;

/**
 * Staff-initiated actions on a hosting service.
 *
 * Anything that talks to a control panel goes through the provisioning queue so
 * the admin UI stays responsive and the action is retried on transient failures.
 * Purely local edits (dates, notes, amounts) are applied immediately.
 */
final class ServiceManager
{
    private Database $db;

    private ServiceRepository $services;

    private ServerRepository $servers;

    private ProvisioningRepository $jobs;

    private ProvisioningService $provisioning;

    private PanelFactory $panels;

    public function __construct(
        ?Database $db = null,
        ?ServiceRepository $services = null,
        ?ServerRepository $servers = null,
        ?ProvisioningRepository $jobs = null,
        ?ProvisioningService $provisioning = null,
        ?PanelFactory $panels = null
    ) {
        $this->db           = $db ?? Database::instance();
        $this->services     = $services ?? new ServiceRepository();
        $this->servers      = $servers ?? new ServerRepository();
        $this->jobs         = $jobs ?? new ProvisioningRepository();
        $this->provisioning = $provisioning ?? new ProvisioningService();
        $this->panels       = $panels ?? new PanelFactory();
    }

    /**
     * @return array{success:bool,message:string}
     */
    public function suspend(int $serviceId, string $reason): array
    {
        $service = $this->services->find($serviceId);
        if ($service === null) {
            return $this->fail('That service no longer exists.');
        }
        if ((string) $service['status'] === 'suspended') {
            return $this->fail('That service is already suspended.');
        }
        if ((string) $service['status'] === 'terminated') {
            return $this->fail('A terminated service cannot be suspended.');
        }

        $reason = $reason !== '' ? $reason : 'Suspended by staff';
        $jobId  = $this->provisioning->enqueueAction('suspend', $serviceId, 'manual-' . gmdate('YmdHis'), 2);

        $this->db->update(
            'provisioning_jobs',
            ['payload' => json_encode(['domain' => (string) $service['domain'], 'reason' => $reason], JSON_UNESCAPED_SLASHES)],
            'id = :jid',
            ['jid' => $jobId]
        );

        AuditLogger::log(
            'service.suspend',
            'services',
            sprintf('Suspension queued for %s. Reason: %s', (string) $service['domain'], $reason),
            'service',
            $serviceId
        );
        AuditLogger::service($serviceId, 'suspend.queued', 'info', 'Suspension queued by staff. Reason: ' . $reason);

        return $this->ok('Suspension queued. It runs on the next provisioning cycle (usually within a few minutes).');
    }

    /**
     * @return array{success:bool,message:string}
     */
    public function unsuspend(int $serviceId): array
    {
        $service = $this->services->find($serviceId);
        if ($service === null) {
            return $this->fail('That service no longer exists.');
        }
        if ((string) $service['status'] === 'active') {
            return $this->fail('That service is already active.');
        }
        if ((string) $service['status'] === 'terminated') {
            return $this->fail('A terminated service cannot be reactivated.');
        }

        $this->provisioning->enqueueAction('unsuspend', $serviceId, 'manual-' . gmdate('YmdHis'), 2);

        AuditLogger::log(
            'service.unsuspend',
            'services',
            sprintf('Reactivation queued for %s', (string) $service['domain']),
            'service',
            $serviceId
        );

        return $this->ok('Reactivation queued.');
    }

    /**
     * Termination is destructive, so the caller must pass the domain typed by the
     * operator and it must match exactly.
     *
     * @return array{success:bool,message:string}
     */
    public function terminate(int $serviceId, string $confirmationDomain, string $reason): array
    {
        $service = $this->services->find($serviceId);
        if ($service === null) {
            return $this->fail('That service no longer exists.');
        }
        if ((string) $service['status'] === 'terminated') {
            return $this->fail('That service is already terminated.');
        }
        if (strtolower(trim($confirmationDomain)) !== strtolower((string) $service['domain'])) {
            return $this->fail('The domain you typed does not match this service. Termination was not performed.');
        }

        $reason = $reason !== '' ? $reason : 'Terminated by staff';

        $this->db->update(
            'services',
            ['cancellation_reason' => substr($reason, 0, 255), 'auto_renew' => 0],
            'id = :sid',
            ['sid' => $serviceId]
        );

        $this->provisioning->enqueueAction('terminate', $serviceId, 'manual-' . gmdate('YmdHis'), 2);

        AuditLogger::log(
            'service.terminate',
            'services',
            sprintf('Termination queued for %s. Reason: %s', (string) $service['domain'], $reason),
            'service',
            $serviceId
        );
        AuditLogger::service($serviceId, 'terminate.queued', 'info', 'Termination queued by staff. Reason: ' . $reason);

        return $this->ok('Termination queued. Hosting data will be removed from the server.');
    }

    /**
     * @return array{success:bool,message:string}
     */
    public function retryProvisioning(int $serviceId): array
    {
        $service = $this->services->find($serviceId);
        if ($service === null) {
            return $this->fail('That service no longer exists.');
        }
        if ((string) $service['status'] === 'active' && (string) $service['provisioning_status'] === 'completed') {
            return $this->fail('That service is already provisioned.');
        }

        // Prefer requeueing the existing job so its history is preserved.
        $requeued = false;
        foreach ($this->jobs->forService($serviceId) as $job) {
            if ((string) $job['action'] === 'create' && in_array((string) $job['status'], ['failed', 'retrying', 'cancelled'], true)) {
                $requeued = $this->jobs->requeue((int) $job['id']);
                break;
            }
        }

        if (!$requeued) {
            $this->provisioning->enqueueCreate($serviceId, 2);
        }

        $this->db->update(
            'services',
            ['provisioning_status' => 'queued', 'status' => 'provisioning', 'last_error' => null],
            'id = :sid',
            ['sid' => $serviceId]
        );

        AuditLogger::log(
            'service.retry_provisioning',
            'provisioning',
            sprintf('Provisioning retry queued for %s', (string) $service['domain']),
            'service',
            $serviceId
        );

        return $this->ok('Provisioning retry queued.');
    }

    /**
     * @return array{success:bool,message:string}
     */
    public function sync(int $serviceId): array
    {
        $service = $this->services->find($serviceId);
        if ($service === null) {
            return $this->fail('That service no longer exists.');
        }

        $this->provisioning->enqueueAction('sync', $serviceId, 'manual-' . gmdate('YmdHis'), 1);

        return $this->ok('Sync queued. The service record updates once the worker runs.');
    }

    /**
     * @return array{success:bool,message:string}
     */
    public function changePackage(int $serviceId, string $package): array
    {
        $package = trim($package);
        if ($package === '') {
            return $this->fail('Enter the CyberPanel package name to switch to.');
        }

        $service = $this->services->find($serviceId);
        if ($service === null) {
            return $this->fail('That service no longer exists.');
        }

        $jobId = $this->provisioning->enqueueAction('change_package', $serviceId, 'pkg-' . md5($package) , 3);
        $this->db->update(
            'provisioning_jobs',
            ['payload' => json_encode(['domain' => (string) $service['domain'], 'package' => $package], JSON_UNESCAPED_SLASHES)],
            'id = :jid',
            ['jid' => $jobId]
        );

        AuditLogger::log(
            'service.change_package',
            'services',
            sprintf('Package change to %s queued for %s', $package, (string) $service['domain']),
            'service',
            $serviceId
        );

        return $this->ok('Package change queued.');
    }

    /**
     * Moves a service to a different server record.
     *
     * This does NOT migrate files: it re-points billing at another server, which
     * is what an operator wants after a manual migration.
     *
     * @return array{success:bool,message:string}
     */
    public function changeServer(int $serviceId, int $serverId): array
    {
        $service = $this->services->find($serviceId);
        if ($service === null) {
            return $this->fail('That service no longer exists.');
        }
        $server = $this->servers->find($serverId);
        if ($server === null) {
            return $this->fail('That server does not exist.');
        }

        $this->db->update('services', ['server_id' => $serverId], 'id = :sid', ['sid' => $serviceId]);
        $this->servers->refreshAccountCounts();

        AuditLogger::log(
            'service.change_server',
            'services',
            sprintf('%s reassigned to server %s', (string) $service['domain'], (string) $server['name']),
            'service',
            $serviceId
        );
        AuditLogger::service(
            $serviceId,
            'server.changed',
            'info',
            'Reassigned to ' . (string) $server['name'] . '. Files are not migrated automatically.'
        );

        return $this->ok('Service reassigned to ' . (string) $server['name'] . '. Remember to migrate the data if needed.');
    }

    /**
     * Local-only edits from the admin service form.
     *
     * @param array{next_due_date?:string,expiry_date?:string,billing_cycle?:string,amount?:float,auto_renew?:bool,domain?:string,admin_notes?:string} $input
     * @return array{success:bool,message:string}
     */
    public function updateDetails(int $serviceId, array $input): array
    {
        $service = $this->services->find($serviceId);
        if ($service === null) {
            return $this->fail('That service no longer exists.');
        }

        $update  = [];
        $changes = [];

        if (isset($input['next_due_date']) && $input['next_due_date'] !== '') {
            $update['next_due_date'] = $input['next_due_date'];
            $changes[]               = 'next due date -> ' . $input['next_due_date'];
        }
        if (isset($input['expiry_date'])) {
            $update['expiry_date'] = $input['expiry_date'] !== '' ? $input['expiry_date'] : null;
        }
        if (isset($input['billing_cycle']) && array_key_exists($input['billing_cycle'], billing_cycles())) {
            $update['billing_cycle'] = $input['billing_cycle'];
            $changes[]               = 'cycle -> ' . cycle_label($input['billing_cycle']);
        }
        if (isset($input['amount'])) {
            $update['amount'] = number_format(round((float) $input['amount'], 2), 2, '.', '');
            $changes[]        = 'amount -> ' . money((float) $input['amount']);
        }
        if (array_key_exists('auto_renew', $input)) {
            $update['auto_renew'] = $input['auto_renew'] ? 1 : 0;
            $changes[]            = 'auto renew ' . ($input['auto_renew'] ? 'on' : 'off');
        }
        if (isset($input['admin_notes'])) {
            $update['admin_notes'] = substr($input['admin_notes'], 0, 5000);
        }

        // The domain can only be corrected while the account does not exist yet.
        if (isset($input['domain']) && $input['domain'] !== '' && strtolower($input['domain']) !== strtolower((string) $service['domain'])) {
            if ((string) $service['provisioning_status'] === 'completed') {
                return $this->fail(
                    'The domain cannot be changed after hosting has been created. Terminate the service and place a new order instead.'
                );
            }
            if ($this->services->domainInUse($input['domain'], $serviceId)) {
                return $this->fail('That domain is already used by another service.');
            }
            $update['domain'] = strtolower($input['domain']);
            $changes[]        = 'domain -> ' . strtolower($input['domain']);
        }

        if ($update === []) {
            return $this->fail('Nothing to update.');
        }

        $this->services->update($serviceId, $update);

        AuditLogger::log(
            'service.updated',
            'services',
            sprintf('%s updated (%s)', (string) $service['domain'], $changes === [] ? 'notes' : implode(', ', $changes)),
            'service',
            $serviceId
        );
        if ($changes !== []) {
            AuditLogger::service($serviceId, 'updated', 'info', 'Staff updated: ' . implode(', ', $changes));
        }

        return $this->ok('Service updated.');
    }

    /**
     * Reveals the stored control panel password to its owner (or staff).
     *
     * Access is logged: it is a credential disclosure.
     *
     * @return array{success:bool,message:string,password:string}
     */
    public function revealPassword(int $serviceId, int $requestedBy, bool $isStaff): array
    {
        $service = $this->services->find($serviceId);
        if ($service === null) {
            return ['success' => false, 'message' => 'That service no longer exists.', 'password' => ''];
        }
        if (!$isStaff && (int) $service['user_id'] !== $requestedBy) {
            return ['success' => false, 'message' => 'Not found.', 'password' => ''];
        }

        $password = Encryption::decrypt((string) ($service['password'] ?? '')) ?? '';
        if ($password === '') {
            return [
                'success'  => false,
                'message'  => 'No stored password is available. Use the control panel password reset, or ask support.',
                'password' => '',
            ];
        }

        AuditLogger::log(
            'service.password_revealed',
            'services',
            sprintf('Control panel password revealed for %s', (string) $service['domain']),
            'service',
            $serviceId,
            $requestedBy
        );

        return ['success' => true, 'message' => 'Password revealed.', 'password' => $password];
    }

    /**
     * Rotates the control panel password through the panel API.
     *
     * @return array{success:bool,message:string}
     */
    public function resetPanelPassword(int $serviceId): array
    {
        $service = $this->services->findDetailed($serviceId);
        if ($service === null) {
            return $this->fail('That service no longer exists.');
        }
        if ((string) $service['provisioning_status'] !== 'completed') {
            return $this->fail('The hosting account has not been created yet.');
        }
        $username = (string) ($service['username'] ?? '');
        if ($username === '') {
            return $this->fail('No control panel username is recorded for this service.');
        }

        $serverId = $service['server_id'] === null ? 0 : (int) $service['server_id'];
        $server   = $serverId > 0 ? $this->servers->find($serverId) : null;
        if ($server === null) {
            return $this->fail('This service is not attached to a server.');
        }

        $newPassword = $this->provisioning->generatePassword();
        $panel       = $this->panels->forServer($server);
        $result      = $panel->changeOwnerPassword($username, $newPassword);

        if (!$result->success) {
            AuditLogger::service($serviceId, 'password.reset_failed', 'failed', $result->shortMessage());

            return $this->fail('The control panel refused the password change: ' . $result->shortMessage(200));
        }

        $this->db->update(
            'services',
            ['password' => Encryption::encrypt($newPassword)],
            'id = :sid',
            ['sid' => $serviceId]
        );

        AuditLogger::log(
            'service.password_reset',
            'services',
            sprintf('Control panel password reset for %s', (string) $service['domain']),
            'service',
            $serviceId,
            Auth::id()
        );
        AuditLogger::service($serviceId, 'password.reset', 'success', 'Control panel password rotated.');

        return $this->ok('Control panel password reset. The new password is available on the service page.');
    }

    /**
     * @return array{success:bool,message:string}
     */
    private function ok(string $message): array
    {
        return ['success' => true, 'message' => $message];
    }

    /**
     * @return array{success:bool,message:string}
     */
    private function fail(string $message): array
    {
        return ['success' => false, 'message' => $message];
    }
}
