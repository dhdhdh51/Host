<?php

declare(strict_types=1);

namespace Modules\Payments;

use App\Core\Database;
use App\Core\Logger;
use App\Repositories\PaymentRepository;
use App\Services\SettingService;

/**
 * Shared plumbing for gateway drivers: settings access, our own payment
 * reference format, HTTP helpers and transaction logging.
 *
 * Every driver records an `initiate` row in payment_transactions before sending
 * the customer away, which is what lets a webhook that arrives with only a
 * gateway order id find the right invoice.
 */
abstract class AbstractGateway implements GatewayInterface
{
    protected Database $db;

    protected PaymentRepository $payments;

    public function __construct(?Database $db = null, ?PaymentRepository $payments = null)
    {
        $this->db       = $db ?? Database::instance();
        $this->payments = $payments ?? new PaymentRepository();
    }

    public function isEnabled(): bool
    {
        return (bool) SettingService::get('payment.' . $this->key() . '.enabled', false);
    }

    public function supportsRefund(): bool
    {
        return false;
    }

    public function refundPayment(array $payment, float $amount, string $reason = ''): GatewayVerification
    {
        return GatewayVerification::error(
            $this->label() . ' does not support API refunds. Refund the customer in the gateway dashboard, then record it here.'
        );
    }

    protected function setting(string $name, mixed $default = null): mixed
    {
        return SettingService::get('payment.' . $this->key() . '.' . $name, $default);
    }

    protected function isLive(): bool
    {
        return (string) $this->setting('mode', 'test') === 'live';
    }

    // -----------------------------------------------------------------------
    // Reference handling
    // -----------------------------------------------------------------------

    /**
     * Our reference sent to the gateway. Contains the invoice id so a webhook
     * can be resolved even if our initiate row was never written.
     */
    protected function makeReference(int $invoiceId): string
    {
        return sprintf('HF%d-%s', $invoiceId, strtoupper(substr(bin2hex(random_bytes(4)), 0, 7)));
    }

    protected function invoiceIdFromReference(string $reference): int
    {
        if (preg_match('/^HF(\d+)-/', trim($reference), $matches) === 1) {
            return (int) $matches[1];
        }

        return 0;
    }

    /**
     * Resolves the invoice for a gateway order id, preferring the recorded
     * initiate row and falling back to parsing our reference.
     */
    protected function resolveInvoiceId(string $gatewayOrderId, string $ourReference = ''): int
    {
        if ($ourReference !== '') {
            $fromReference = $this->invoiceIdFromReference($ourReference);
            if ($fromReference > 0) {
                return $fromReference;
            }
        }

        if ($gatewayOrderId !== '') {
            $row = $this->payments->findTransactionByGatewayOrder($this->key(), $gatewayOrderId);
            if ($row !== null && $row['invoice_id'] !== null) {
                return (int) $row['invoice_id'];
            }

            $fromGateway = $this->invoiceIdFromReference($gatewayOrderId);
            if ($fromGateway > 0) {
                return $fromGateway;
            }
        }

        return 0;
    }

    /**
     * Records that a payment attempt started.
     *
     * @param array<string,mixed> $response sanitised
     */
    protected function recordInitiate(
        int $invoiceId,
        int $userId,
        string $reference,
        string $gatewayOrderId,
        float $amount,
        string $currency,
        array $response = []
    ): void {
        $this->payments->recordTransaction([
            'invoice_id'         => $invoiceId,
            'user_id'            => $userId,
            'gateway'            => $this->key(),
            'type'               => 'initiate',
            'gateway_order_id'   => $gatewayOrderId !== '' ? $gatewayOrderId : $reference,
            'gateway_payment_id' => null,
            'idempotency_key'    => $this->key() . ':initiate:' . $reference,
            'amount'             => number_format($amount, 2, '.', ''),
            'currency'           => $currency,
            'status'             => 'initiated',
            'message'            => 'Payment attempt started.',
            'response'           => $response === [] ? null : json_encode(Logger::redact($response), JSON_UNESCAPED_SLASHES),
        ]);
    }

    /**
     * Records a verification/webhook observation. Returns false when this exact
     * observation was already stored (duplicate delivery).
     *
     * @param array<string,mixed> $response
     */
    protected function recordObservation(
        int $invoiceId,
        string $type,
        string $gatewayOrderId,
        string $gatewayPaymentId,
        float $amount,
        string $currency,
        string $status,
        string $message,
        array $response = []
    ): bool {
        return $this->payments->recordTransaction([
            'invoice_id'         => $invoiceId > 0 ? $invoiceId : null,
            'gateway'            => $this->key(),
            'type'               => $type,
            'gateway_order_id'   => $gatewayOrderId !== '' ? $gatewayOrderId : null,
            'gateway_payment_id' => $gatewayPaymentId !== '' ? $gatewayPaymentId : null,
            // Same gateway payment + same observation type = same event.
            'idempotency_key'    => $this->key() . ':' . $type . ':' . ($gatewayPaymentId !== '' ? $gatewayPaymentId : $gatewayOrderId),
            'amount'             => number_format($amount, 2, '.', ''),
            'currency'           => $currency !== '' ? $currency : (string) SettingService::get('billing.currency', 'INR'),
            'status'             => substr($status, 0, 40),
            'message'            => substr($message, 0, 500),
            'response'           => $response === [] ? null : json_encode(Logger::redact($response), JSON_UNESCAPED_SLASHES),
        ]);
    }

    // -----------------------------------------------------------------------
    // HTTP
    // -----------------------------------------------------------------------

    /**
     * @param array<string,mixed>  $body
     * @param list<string>         $headers
     * @return array{status:int,body:string,json:array<string,mixed>,error:string}
     */
    protected function httpJson(string $method, string $url, array $body = [], array $headers = [], ?string $basicAuth = null): array
    {
        $headers[] = 'Content-Type: application/json';
        $headers[] = 'Accept: application/json';

        $curl = curl_init();
        $opts = [
            CURLOPT_URL            => $url,
            CURLOPT_CUSTOMREQUEST  => strtoupper($method),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CONNECTTIMEOUT => 12,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT      => 'HostFlow/1.0',
        ];
        if ($body !== []) {
            $opts[CURLOPT_POSTFIELDS] = (string) json_encode($body, JSON_UNESCAPED_SLASHES);
        }
        if ($basicAuth !== null) {
            $opts[CURLOPT_USERPWD] = $basicAuth;
        }
        curl_setopt_array($curl, $opts);

        $raw    = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error  = curl_error($curl);
        curl_close($curl);

        if ($raw === false) {
            return ['status' => $status, 'body' => '', 'json' => [], 'error' => $error !== '' ? $error : 'Request failed.'];
        }

        $json = json_decode((string) $raw, true);

        return [
            'status' => $status,
            'body'   => (string) $raw,
            'json'   => is_array($json) ? $json : [],
            'error'  => '',
        ];
    }

    /**
     * @param array<string,scalar> $fields
     * @return array{status:int,body:string,error:string}
     */
    protected function httpForm(string $url, array $fields): array
    {
        $curl = curl_init();
        curl_setopt_array($curl, [
            CURLOPT_URL            => $url,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query($fields),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CONNECTTIMEOUT => 12,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT      => 'HostFlow/1.0',
        ]);

        $raw    = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error  = curl_error($curl);
        curl_close($curl);

        return [
            'status' => $status,
            'body'   => $raw === false ? '' : (string) $raw,
            'error'  => $raw === false ? ($error !== '' ? $error : 'Request failed.') : '',
        ];
    }

    /**
     * Compares the amount a gateway reports with the invoice balance.
     *
     * Under-payment is reported so the caller can hold the invoice as partially
     * paid; over-payment is tolerated (money is never rejected) but flagged.
     *
     * @param array<string,mixed> $invoice
     * @return array{ok:bool,message:string}
     */
    protected function verifyAmount(array $invoice, float $paid): array
    {
        $expected = round((float) $invoice['balance'], 2);
        $paid     = round($paid, 2);

        if (abs($paid - $expected) <= 0.01) {
            return ['ok' => true, 'message' => ''];
        }
        if ($paid > $expected) {
            Logger::warning('Gateway reported an overpayment', [
                'gateway'    => $this->key(),
                'invoice_id' => (int) $invoice['id'],
                'expected'   => $expected,
                'paid'       => $paid,
            ]);

            return ['ok' => true, 'message' => 'Amount received exceeds the invoice balance; review for a partial refund.'];
        }

        return [
            'ok'      => false,
            'message' => sprintf(
                'Amount mismatch: expected %s but the gateway reported %s.',
                number_format($expected, 2),
                number_format($paid, 2)
            ),
        ];
    }
}
