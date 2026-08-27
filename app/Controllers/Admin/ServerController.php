<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Response;
use App\Repositories\ServerRepository;
use App\Services\AuditLogger;
use Modules\CyberPanel\PanelFactory;

/**
 * CyberPanel server management.
 *
 * API credentials are written through ServerRepository::setCredential(), which
 * encrypts them, and are never echoed back into a form - the UI shows only
 * whether a credential is stored.
 */
final class ServerController extends Controller
{
    public function index(): Response
    {
        $params  = $this->listParams();
        $servers = new ServerRepository();

        $servers->refreshAccountCounts();

        return $this->view('admin/servers/index', [
            'layout'    => 'admin',
            'metaTitle' => 'CyberPanel servers',
            'paginator' => $servers->paginateAdmin($params['page'], $params['perPage'], '/admin/servers'),
        ]);
    }

    public function create(): Response
    {
        return $this->view('admin/servers/form', [
            'layout'      => 'admin',
            'metaTitle'   => 'Add server',
            'server'      => null,
            'credentials' => ['api_password' => false, 'api_token' => false, 'ssh_key' => false],
        ]);
    }

    public function edit(): Response
    {
        $id      = $this->request->routeInt('id');
        $servers = new ServerRepository();
        $server  = $servers->find($id);

        if ($server === null) {
            $this->notFound('That server could not be found.');
        }

        return $this->view('admin/servers/form', [
            'layout'      => 'admin',
            'metaTitle'   => (string) $server['name'],
            'server'      => $server,
            'credentials' => $servers->credentialFlags($id),
            'apiBaseUrl'  => $servers->apiBaseUrl($server),
            'liveAccounts' => (int) $servers->db()->scalar(
                'SELECT COUNT(*) FROM services WHERE server_id = ? AND status IN ("active","suspended")',
                [$id]
            ),
        ]);
    }

    public function store(): Response
    {
        $data    = $this->serverInput(0);
        $servers = new ServerRepository();

        $serverId = $servers->create($this->serverRow($data));
        $this->saveCredentials($serverId);

        AuditLogger::log(
            'server.created',
            'servers',
            sprintf('CyberPanel server "%s" (%s) added', (string) $data['name'], (string) $data['hostname']),
            'server',
            $serverId
        );

        return $this->success('Server saved. Use "Test connection" to confirm the credentials work.', '/admin/servers/' . $serverId);
    }

    public function update(): Response
    {
        $id      = $this->request->routeInt('id');
        $servers = new ServerRepository();

        if ($servers->find($id) === null) {
            $this->notFound('That server could not be found.');
        }

        $data = $this->serverInput($id);
        $servers->update($id, $this->serverRow($data));
        $this->saveCredentials($id);

        AuditLogger::log('server.updated', 'servers', sprintf('Server "%s" updated', (string) $data['name']), 'server', $id);

        return $this->success('Server updated.', '/admin/servers/' . $id);
    }

    /**
     * Live connection test against the CyberPanel API.
     */
    public function test(): Response
    {
        $id      = $this->request->routeInt('id');
        $servers = new ServerRepository();
        $server  = $servers->find($id);

        if ($server === null) {
            $this->notFound('That server could not be found.');
        }

        try {
            $panel  = (new PanelFactory($servers))->forServer($server);
            $result = $panel->testConnection();
        } catch (\Throwable $e) {
            $servers->recordStatus($id, false, $e->getMessage());

            return $this->error('The connection test could not run: ' . $e->getMessage(), '/admin/servers/' . $id);
        }

        $servers->recordStatus($id, $result->success, $result->shortMessage(240));

        AuditLogger::log(
            'server.tested',
            'servers',
            sprintf(
                'Connection test for "%s": %s',
                (string) $server['name'],
                $result->success ? 'success' : 'failed - ' . $result->shortMessage(200)
            ),
            'server',
            $id
        );

        if ($this->request->isAjax()) {
            return $this->json(['success' => $result->success, 'message' => $result->message]);
        }

        return $result->success
            ? $this->success($result->message, '/admin/servers/' . $id)
            : $this->error($result->message, '/admin/servers/' . $id);
    }

    /**
     * Fetches the package list from CyberPanel so an operator can copy exact
     * names into products instead of guessing them.
     */
    public function packages(): Response
    {
        $id      = $this->request->routeInt('id');
        $servers = new ServerRepository();
        $server  = $servers->find($id);

        if ($server === null) {
            $this->notFound('That server could not be found.');
        }

        try {
            $result = (new PanelFactory($servers))->forServer($server)->listPackages();
        } catch (\Throwable $e) {
            return $this->error('Packages could not be fetched: ' . $e->getMessage(), '/admin/servers/' . $id);
        }

        if (!$result->success) {
            return $this->error('Packages could not be fetched: ' . $result->shortMessage(200), '/admin/servers/' . $id);
        }

        /** @var list<string> $packages */
        $packages = is_array($result->value('packages')) ? $result->value('packages') : [];

        if ($this->request->isAjax()) {
            return $this->json(['success' => true, 'packages' => $packages]);
        }

        return $this->success(
            $packages === []
                ? 'CyberPanel returned no packages. Create one in CyberPanel first.'
                : 'Packages on this server: ' . implode(', ', array_slice($packages, 0, 30)),
            '/admin/servers/' . $id
        );
    }

    public function destroy(): Response
    {
        $id      = $this->request->routeInt('id');
        $servers = new ServerRepository();
        $server  = $servers->find($id);

        if ($server === null) {
            $this->notFound('That server could not be found.');
        }

        if ($servers->hasServices($id)) {
            return $this->error(
                'This server still has active or suspended services. Move or terminate them before deleting it.',
                '/admin/servers/' . $id
            );
        }

        $servers->delete($id);
        AuditLogger::log('server.deleted', 'servers', sprintf('Server "%s" deleted', (string) $server['name']), 'server', $id);

        return $this->success('Server deleted.', '/admin/servers');
    }

    // -----------------------------------------------------------------------

    /**
     * @return array<string,mixed>
     */
    private function serverInput(int $ignoreId): array
    {
        return $this->validate([
            'name'         => 'required|max:120|unique:servers,name' . ($ignoreId > 0 ? ',' . $ignoreId : ''),
            'hostname'     => 'required|hostname|max:190',
            'ip_address'   => 'required|ip',
            'api_endpoint' => 'max:255',
            'port'         => 'required|integer|min:1|max:65535',
            'api_username' => 'required|max:120',
            'panel_url'    => 'max:255',
            'max_accounts' => 'integer|min:0',
            'status'       => 'required|in:active,inactive,maintenance',
            'nameserver1'  => 'max:190',
            'nameserver2'  => 'max:190',
            'nameserver3'  => 'max:190',
            'nameserver4'  => 'max:190',
            'notes'        => 'max:5000',
        ], [
            'api_username' => 'CyberPanel admin username',
            'api_endpoint' => 'API endpoint',
        ]);
    }

    /**
     * @param  array<string,mixed> $data
     * @return array<string,mixed>
     */
    private function serverRow(array $data): array
    {
        return [
            'name'         => (string) $data['name'],
            'hostname'     => strtolower((string) $data['hostname']),
            'ip_address'   => (string) $data['ip_address'],
            'panel_type'   => 'cyberpanel',
            'api_endpoint' => ($data['api_endpoint'] ?? '') !== '' ? rtrim((string) $data['api_endpoint'], '/') : null,
            'port'         => (int) $data['port'],
            'ssl_enabled'  => $this->request->bool('ssl_enabled') ? 1 : 0,
            'verify_ssl'   => $this->request->bool('verify_ssl') ? 1 : 0,
            'api_username' => (string) $data['api_username'],
            'status'       => (string) $data['status'],
            'max_accounts' => max(0, (int) ($data['max_accounts'] ?? 0)),
            'panel_url'    => ($data['panel_url'] ?? '') !== '' ? rtrim((string) $data['panel_url'], '/') : null,
            'nameserver1'  => ($data['nameserver1'] ?? '') !== '' ? strtolower((string) $data['nameserver1']) : null,
            'nameserver2'  => ($data['nameserver2'] ?? '') !== '' ? strtolower((string) $data['nameserver2']) : null,
            'nameserver3'  => ($data['nameserver3'] ?? '') !== '' ? strtolower((string) $data['nameserver3']) : null,
            'nameserver4'  => ($data['nameserver4'] ?? '') !== '' ? strtolower((string) $data['nameserver4']) : null,
            'notes'        => ($data['notes'] ?? '') !== '' ? (string) $data['notes'] : null,
        ];
    }

    /**
     * Stores credentials only when the operator actually typed something, so an
     * empty field never wipes a working password by accident. Clearing is done
     * explicitly with the "remove" checkbox.
     */
    private function saveCredentials(int $serverId): void
    {
        $servers = new ServerRepository();

        $password = (string) $this->request->post('api_password', '');
        if ($password !== '') {
            $servers->setCredential($serverId, 'api_password', $password);
        } elseif ($this->request->bool('remove_api_password')) {
            $servers->setCredential($serverId, 'api_password', '');
        }

        $token = trim((string) $this->request->post('api_token', ''));
        if ($token !== '') {
            $servers->setCredential($serverId, 'api_token', $token);
        } elseif ($this->request->bool('remove_api_token')) {
            $servers->setCredential($serverId, 'api_token', '');
        }
    }
}
