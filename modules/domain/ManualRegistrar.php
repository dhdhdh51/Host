<?php

declare(strict_types=1);

namespace Modules\Domain;

use App\Repositories\ServerRepository;
use App\Services\SettingService;

/**
 * The default "registrar": none.
 *
 * Domains are recorded and tracked in HostFlow, but registration, renewal and
 * nameserver changes happen wherever the operator actually manages DNS. Every
 * method reports honestly that a human has to act - nothing pretends to succeed.
 */
final class ManualRegistrar implements RegistrarInterface
{
    public function key(): string
    {
        return 'manual';
    }

    public function label(): string
    {
        return 'Manually managed';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function checkAvailability(string $domain): array
    {
        return [
            'available' => false,
            'message'   => 'Availability lookups need a registrar module. Check the domain with your registrar.',
            'price'     => null,
        ];
    }

    public function register(array $params): array
    {
        return [
            'success'     => false,
            'message'     => 'Register ' . ($params['domain'] ?? 'the domain')
                . ' with your registrar, then record its expiry date here.',
            'expiry_date' => null,
        ];
    }

    public function renew(string $domain, int $years): array
    {
        return [
            'success'     => false,
            'message'     => 'Renew ' . $domain . ' with your registrar, then update the expiry date here.',
            'expiry_date' => null,
        ];
    }

    public function updateNameservers(string $domain, array $nameservers): array
    {
        return [
            'success' => false,
            'message' => 'Update the nameservers for ' . $domain . ' at your registrar. The values are stored here for reference.',
        ];
    }

    public function getInfo(string $domain): array
    {
        return [
            'success'     => false,
            'message'     => 'WHOIS lookups need a registrar module.',
            'expiry_date' => null,
            'status'      => 'unknown',
            'nameservers' => [],
        ];
    }

    /**
     * Suggested nameservers to hand a customer: whatever the active servers
     * advertise, falling back to nothing rather than inventing hostnames.
     *
     * @return list<string>
     */
    public static function suggestedNameservers(?int $serverId = null): array
    {
        $servers = new ServerRepository();
        $server  = $serverId !== null && $serverId > 0 ? $servers->find($serverId) : null;

        if ($server === null) {
            foreach ($servers->activeServers() as $candidate) {
                if (trim((string) ($candidate['nameserver1'] ?? '')) !== '') {
                    $server = $candidate;
                    break;
                }
            }
        }

        if ($server === null) {
            return [];
        }

        return array_values(array_filter([
            trim((string) ($server['nameserver1'] ?? '')),
            trim((string) ($server['nameserver2'] ?? '')),
            trim((string) ($server['nameserver3'] ?? '')),
            trim((string) ($server['nameserver4'] ?? '')),
        ]));
    }
}
