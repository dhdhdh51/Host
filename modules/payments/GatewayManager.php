<?php

declare(strict_types=1);

namespace Modules\Payments;

use App\Services\SettingService;
use Modules\Payments\Cashfree\CashfreeGateway;
use Modules\Payments\Manual\ManualGateway;
use Modules\Payments\PayU\PayuGateway;
use Modules\Payments\Razorpay\RazorpayGateway;

/**
 * Gateway registry.
 *
 * The rest of the application asks for gateways by key and never constructs a
 * driver directly, so registering a new provider is a one-line change here.
 */
final class GatewayManager
{
    /** @var array<string,class-string<GatewayInterface>> */
    private const DRIVERS = [
        'razorpay' => RazorpayGateway::class,
        'payu'     => PayuGateway::class,
        'cashfree' => CashfreeGateway::class,
        'manual'   => ManualGateway::class,
    ];

    /** @var array<string,GatewayInterface> */
    private array $instances = [];

    public function get(string $key): ?GatewayInterface
    {
        $key = strtolower(trim($key));
        if (!isset(self::DRIVERS[$key])) {
            return null;
        }
        if (!isset($this->instances[$key])) {
            $class                  = self::DRIVERS[$key];
            $this->instances[$key]  = new $class();
        }

        return $this->instances[$key];
    }

    /**
     * Gateways a customer may actually choose: enabled and configured.
     *
     * @return array<string,GatewayInterface>
     */
    public function available(): array
    {
        $available = [];
        foreach (array_keys(self::DRIVERS) as $key) {
            $gateway = $this->get($key);
            if ($gateway !== null && $gateway->isEnabled() && $gateway->isConfigured()) {
                $available[$key] = $gateway;
            }
        }

        return $available;
    }

    /**
     * Every registered driver, for the admin settings screen.
     *
     * @return array<string,GatewayInterface>
     */
    public function all(): array
    {
        $all = [];
        foreach (array_keys(self::DRIVERS) as $key) {
            $gateway = $this->get($key);
            if ($gateway !== null) {
                $all[$key] = $gateway;
            }
        }

        return $all;
    }

    public function defaultKey(): string
    {
        $configured = (string) SettingService::get('payment.default_gateway', 'manual');
        $available  = $this->available();

        if (isset($available[$configured])) {
            return $configured;
        }

        return $available === [] ? '' : (string) array_key_first($available);
    }

    /**
     * Resolves the gateway to use for a checkout attempt, falling back to the
     * default when the requested key is unavailable.
     */
    public function resolve(string $requested): ?GatewayInterface
    {
        $available = $this->available();
        if (isset($available[$requested])) {
            return $available[$requested];
        }

        $default = $this->defaultKey();

        return $default !== '' ? ($available[$default] ?? null) : null;
    }

    public static function keys(): array
    {
        return array_keys(self::DRIVERS);
    }
}
