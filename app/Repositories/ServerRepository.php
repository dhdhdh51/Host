<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Encryption;
use App\Core\Paginator;

/**
 * CyberPanel servers and their encrypted credentials.
 *
 * Credentials are stored in `server_credentials`, encrypted with the app key.
 * Only the provisioning layer ever calls credentialsFor(); the customer panel
 * receives nothing but the public panel URL and nameservers.
 */
final class ServerRepository extends BaseRepository
{
    protected string $table = 'servers';

    /** @return list<array<string,mixed>> */
    public function all(): array
    {
        return $this->db->select('SELECT * FROM servers ORDER BY name');
    }

    /** @return list<array<string,mixed>> */
    public function activeServers(): array
    {
        return $this->db->select('SELECT * FROM servers WHERE status = "active" ORDER BY name');
    }

    /** @return list<array<string,mixed>> */
    public function selectList(): array
    {
        return $this->db->select('SELECT id, name, hostname, status FROM servers ORDER BY name');
    }

    /**
     * @param array<string,mixed> $queryParams
     */
    public function paginateAdmin(int $page, int $perPage, string $baseUrl = '', array $queryParams = []): Paginator
    {
        $select = 'SELECT s.*,
                          (SELECT COUNT(*) FROM services sv WHERE sv.server_id = s.id AND sv.status IN ("active","suspended")) AS live_accounts
                   FROM servers s ORDER BY s.name';
        $count  = 'SELECT COUNT(*) FROM servers';

        return $this->paginateQuery($select, $count, [], $page, $perPage, $baseUrl, $queryParams);
    }

    /**
     * Chooses the server for a new service: the product's pinned server when
     * set, otherwise the active server with the most free capacity.
     *
     * @return array<string,mixed>|null
     */
    public function selectForProvisioning(?int $preferredServerId): ?array
    {
        if ($preferredServerId !== null && $preferredServerId > 0) {
            $server = $this->find($preferredServerId);
            if ($server !== null && (string) $server['status'] === 'active') {
                return $server;
            }
        }

        // max_accounts = 0 means unlimited; those sort last so finite servers fill first.
        // The derived table keeps the capacity filter valid under ONLY_FULL_GROUP_BY.
        return $this->db->selectOne(
            'SELECT t.* FROM (
                 SELECT s.*,
                        (SELECT COUNT(*) FROM services sv
                          WHERE sv.server_id = s.id AND sv.status IN ("active","suspended","provisioning")) AS used
                 FROM servers s
                 WHERE s.status = "active"
             ) t
             WHERE t.max_accounts = 0 OR t.used < t.max_accounts
             ORDER BY (t.max_accounts = 0) ASC, (t.max_accounts - t.used) DESC
             LIMIT 1'
        );
    }

    /**
     * Decrypted credentials for API use.
     *
     * @return array{username:string,password:string,token:string}
     */
    public function credentialsFor(int $serverId): array
    {
        $server = $this->find($serverId);
        $rows   = $this->db->select('SELECT type, value FROM server_credentials WHERE server_id = ?', [$serverId]);

        $out = [
            'username' => (string) ($server['api_username'] ?? ''),
            'password' => '',
            'token'    => '',
        ];

        foreach ($rows as $row) {
            $plain = Encryption::decrypt((string) $row['value']) ?? '';
            if ((string) $row['type'] === 'api_password') {
                $out['password'] = $plain;
            } elseif ((string) $row['type'] === 'api_token') {
                $out['token'] = $plain;
            }
        }

        return $out;
    }

    public function setCredential(int $serverId, string $type, string $plain): void
    {
        if (!in_array($type, ['api_password', 'api_token', 'ssh_key'], true)) {
            return;
        }
        if ($plain === '') {
            $this->db->delete('server_credentials', 'server_id = ? AND type = ?', [$serverId, $type]);

            return;
        }

        $this->db->upsert(
            'server_credentials',
            [
                'server_id' => $serverId,
                'type'      => $type,
                'value'     => (string) Encryption::encrypt($plain),
            ],
            ['value']
        );
    }

    /** @return array<string,bool> which credential types are stored */
    public function credentialFlags(int $serverId): array
    {
        $rows = $this->db->select('SELECT type FROM server_credentials WHERE server_id = ?', [$serverId]);
        $out  = ['api_password' => false, 'api_token' => false, 'ssh_key' => false];
        foreach ($rows as $row) {
            $out[(string) $row['type']] = true;
        }

        return $out;
    }

    public function recordStatus(int $serverId, bool $online, string $message = ''): void
    {
        $this->db->update(
            'servers',
            [
                'last_status'         => $online ? 'online' : 'offline',
                'last_status_at'      => gmdate('Y-m-d H:i:s'),
                'last_status_message' => substr($message, 0, 255),
            ],
            'id = :sid',
            ['sid' => $serverId]
        );
    }

    public function refreshAccountCounts(): void
    {
        $this->db->query(
            'UPDATE servers s
             SET current_accounts = (
                 SELECT COUNT(*) FROM services sv
                 WHERE sv.server_id = s.id AND sv.status IN ("active","suspended","provisioning")
             )'
        );
    }

    public function hasServices(int $serverId): bool
    {
        return (int) $this->db->scalar(
            'SELECT COUNT(*) FROM services WHERE server_id = ? AND status NOT IN ("terminated","cancelled")',
            [$serverId]
        ) > 0;
    }

    /**
     * Builds the base URL for API calls from stored fields, so an operator can
     * override it per server (CyberPanel behind a proxy, non-standard port).
     */
    public function apiBaseUrl(array $server): string
    {
        $endpoint = trim((string) ($server['api_endpoint'] ?? ''));
        if ($endpoint !== '') {
            return rtrim($endpoint, '/');
        }

        $scheme = ((int) ($server['ssl_enabled'] ?? 1) === 1) ? 'https' : 'http';
        $host   = (string) ($server['hostname'] ?? '');
        if ($host === '') {
            $host = (string) ($server['ip_address'] ?? '');
        }
        $port = (int) ($server['port'] ?? 8090);

        return sprintf('%s://%s:%d', $scheme, $host, $port);
    }
}
