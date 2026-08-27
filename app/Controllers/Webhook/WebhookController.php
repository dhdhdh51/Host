<?php

declare(strict_types=1);

namespace App\Controllers\Webhook;

use App\Core\Controller;
use App\Core\Logger;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Services\CheckoutService;

/**
 * Gateway webhook endpoint: /webhook/{gateway}
 *
 * Exempt from CSRF (see CsrfMiddleware) because it is a server-to-server call.
 * Authentication is the gateway's signature over the raw body, verified inside
 * the driver. Nothing here trusts the payload before that check passes.
 */
final class WebhookController extends Controller
{
    public function handle(): Response
    {
        $gateway = strtolower((string) $this->request->routeParam('gateway', ''));
        if (preg_match('/^[a-z0-9_]{2,20}$/', $gateway) !== 1) {
            return Response::json(['status' => 'rejected'], 404);
        }

        // Coarse flood protection; a legitimate gateway stays far below this.
        if (!RateLimiter::attempt('webhook:' . $gateway . ':' . Request::clientIp(), 300, 300)) {
            Logger::warning('Webhook rate limit hit', ['gateway' => $gateway, 'ip' => Request::clientIp()]);

            return Response::json(['status' => 'throttled'], 429);
        }

        $rawBody = $this->request->rawBody();
        $result  = (new CheckoutService())->handleWebhook($gateway, $rawBody, $this->collectHeaders());

        return Response::json(['status' => $result['body']], $result['http_status']);
    }

    /**
     * Some gateways probe the endpoint with a GET before enabling it.
     */
    public function ping(): Response
    {
        return Response::json([
            'status'  => 'ok',
            'message' => 'Webhook endpoint is reachable. Send events as POST.',
        ]);
    }

    /**
     * @return array<string,string> lower-cased header names
     */
    private function collectHeaders(): array
    {
        $headers = [];

        if (function_exists('getallheaders')) {
            $raw = getallheaders();
            if (is_array($raw)) {
                foreach ($raw as $name => $value) {
                    $headers[strtolower((string) $name)] = (string) $value;
                }
            }
        }

        // Fall back to $_SERVER (getallheaders is unavailable on some FPM setups).
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with((string) $key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr((string) $key, 5)));
                if (!isset($headers[$name])) {
                    $headers[$name] = (string) $value;
                }
            }
        }

        return $headers;
    }
}
