<?php

declare(strict_types=1);

namespace Modules\CyberPanel;

use App\Repositories\ServerRepository;
use RuntimeException;

/**
 * Builds a control panel driver for a server row.
 *
 * Adding support for another panel means adding one case here plus a class that
 * implements ControlPanelInterface; the billing core is untouched.
 */
final class PanelFactory
{
    public function __construct(private readonly ServerRepository $servers = new ServerRepository())
    {
    }

    /**
     * @param array<string,mixed> $server
     */
    public function forServer(array $server): ControlPanelInterface
    {
        $panelType = strtolower((string) ($server['panel_type'] ?? 'cyberpanel'));
        $serverId  = (int) ($server['id'] ?? 0);

        $credentials = $serverId > 0
            ? $this->servers->credentialsFor($serverId)
            : ['username' => (string) ($server['api_username'] ?? ''), 'password' => '', 'token' => ''];

        return match ($panelType) {
            'cyberpanel' => new CyberPanelClient($server, $credentials),
            default      => throw new RuntimeException('No driver is registered for panel type "' . $panelType . '".'),
        };
    }

    public function forServerId(int $serverId): ControlPanelInterface
    {
        $server = $this->servers->find($serverId);
        if ($server === null) {
            throw new RuntimeException('Server #' . $serverId . ' no longer exists.');
        }

        return $this->forServer($server);
    }
}
