<?php

declare(strict_types=1);

namespace Modules\Payments\PayU;

use App\Core\Logger;
use App\Repositories\InvoiceRepository;
use App\Services\SettingService;
use Modules\Payments\AbstractGateway;
use Modules\Payments\GatewayVerification;
use Modules\Payments\PaymentIntent;

/**
 * PayU India (hosted checkout).
 *
 * Flow
 * ----
 *  1. We POST a signed form to PayU:
 *       hash = sha512(key|txnid|amount|productinfo|firstname|email|udf1|udf2|udf3|udf4|udf5||||||SALT)
 *  2. PayU redirects the customer back to `surl`/`furl` with a reverse hash:
 *       hash = sha512(SALT|status||||||udf5|udf4|udf3|udf2|udf1|email|firstname|productinfo|amount|txnid|key)
 *  3. Because a browser POST is never authoritative, verifyReturn() also calls
 *     the `verify_payment` server-to-server command and only trusts that answer:
 *       hash = sha512(key|command|var1|SALT)
 *
 * Endpoints:
 *   test  https://test.payu.in/_payment    | https://test.payu.in/merchant/postservice?form=2
 *   live  https://secure.payu.in/_payment  | https://info.payu.in/merchant/postservice?form=2
 */
final class PayuGateway extends AbstractGateway
{
    public function key(): string
    {
        return 'payu';
    }

    public function label(): string
    {
        return 'Card / UPI / Netbanking (PayU)';
    }

    public function isConfigured(): bool
    {
        return $this->merchantKey() !== '' && $this->salt() !== '';
    }

    private function merchantKey(): string
    {
        return trim((string) $this->setting('merchant_key', ''));
    }

    private function salt(): string
    {
        return trim((string) $this->setting('merchant_salt', ''));
    }

    private function paymentUrl(): string
    {
        return $this->isLive() ? 'https://secure.payu.in/_payment' : 'https://test.payu.in/_payment';
    }

    private function serviceUrl(): string
    {
        return $this->isLive()
            ? 'https://info.payu.in/merchant/postservice?form=2'
            : 'https://test.payu.in/merchant/postservice?form=2';
    }

    public function initiatePayment(array $context): PaymentIntent
    {
        if (!$this->isConfigured()) {
            return PaymentIntent::error($this->key(), 'PayU is not configured. Add the merchant key and salt in admin settings.');
        }

        $invoice  = $context['invoice'];
        $customer = $context['customer'];
        $amount   = round((float) $invoice['balance'], 2);

        if ($amount <= 0) {
            return PaymentIntent::error($this->key(), 'This invoice has nothing left to pay.');
        }

        // PayU restricts txnid to alphanumerics and a few separators.
        $txnid = substr(preg_replace('/[^A-Za-z0-9-]/', '', $this->makeReference((int) $invoice['id'])) ?? '', 0, 30);

        $amountString = number_format($amount, 2, '.', '');
        $productInfo  = 'Invoice ' . (string) $invoice['invoice_number'];
        $firstName    = $this->clean((string) ($customer['first_name'] ?? 'Customer'));
        $email        = (string) ($customer['email'] ?? '');
        $phone        = preg_replace('/[^0-9]/', '', (string) ($customer['phone'] ?? '')) ?? '';

        $fields = [
            'key'         => $this->merchantKey(),
            'txnid'       => $txnid,
            'amount'      => $amountString,
            'productinfo' => $productInfo,
            'firstname'   => $firstName,
            'email'       => $email,
            'phone'       => $phone !== '' ? $phone : '0000000000',
            'surl'        => $context['return_url'],
            'furl'        => $context['return_url'],
            'udf1'        => (string) (int) $invoice['id'],
            'udf2'        => '',
            'udf3'        => '',
            'udf4'        => '',
            'udf5'        => '',
        ];

        $fields['hash'] = $this->requestHash($fields);

        $this->recordInitiate(
            (int) $invoice['id'],
            (int) $invoice['user_id'],
            $txnid,
            $txnid,
            $amount,
            strtoupper((string) $invoice['currency']),
            ['txnid' => $txnid, 'mode' => $this->isLive() ? 'live' : 'test']
        );

        return PaymentIntent::redirectPost($this->key(), $this->paymentUrl(), $fields, $txnid);
    }

    public function verifyReturn(array $params): GatewayVerification
    {
        $txnid  = trim((string) ($params['txnid'] ?? ''));
        $status = strtolower(trim((string) ($params['status'] ?? '')));

        if ($txnid === '') {
            return GatewayVerification::notPaid('cancelled', 'The payment was not completed. Nothing has been charged.');
        }

        // Reverse hash check first: it proves the response really came from PayU.
        $providedHash = trim((string) ($params['hash'] ?? ''));
        if ($providedHash !== '' && !hash_equals($this->responseHash($params), $providedHash)) {
            Logger::warning('PayU reverse hash mismatch', ['txnid' => $txnid]);

            return GatewayVerification::invalid(
                'The payment response could not be verified. If you were charged, contact support quoting ' . $txnid . '.'
            );
        }

        // Authoritative check: ask PayU for the transaction status.
        $verification = $this->verifyWithApi($txnid);
        if ($verification !== null) {
            return $verification;
        }

        // API unreachable: never mark paid from the browser response alone.
        if ($status === 'success') {
            return GatewayVerification::notPaid(
                'pending',
                'PayU reported success but we could not confirm it with their servers yet. '
                . 'Your payment is safe - the invoice updates automatically once confirmed.',
                $this->invoiceIdFromReference($txnid),
                $txnid
            );
        }

        return GatewayVerification::notPaid(
            'failed',
            'PayU reported that the payment did not complete.',
            $this->invoiceIdFromReference($txnid),
            $txnid
        );
    }

    /**
     * PayU delivers server-to-server notifications in the same shape as the
     * browser response, so the same reverse hash plus verify_payment applies.
     */
    public function handleWebhook(string $rawBody, array $headers): GatewayVerification
    {
        $params = [];
        parse_str($rawBody, $params);

        if ($params === []) {
            $decoded = json_decode($rawBody, true);
            $params  = is_array($decoded) ? $decoded : [];
        }
        if ($params === []) {
            return GatewayVerification::invalid('PayU webhook body could not be parsed.');
        }

        $txnid = trim((string) ($params['txnid'] ?? ''));
        if ($txnid === '') {
            return GatewayVerification::invalid('PayU webhook contained no txnid.');
        }

        $providedHash = trim((string) ($params['hash'] ?? ''));
        if ($providedHash === '' || !hash_equals($this->responseHash($params), $providedHash)) {
            return GatewayVerification::invalid('PayU webhook hash mismatch.');
        }

        $verification = $this->verifyWithApi($txnid);

        return $verification ?? GatewayVerification::error('PayU verification API was unreachable; the webhook will be retried.');
    }

    // -----------------------------------------------------------------------

    /**
     * Calls PayU's `verify_payment` command. Returns null when the call itself
     * failed (so the caller can decide to wait rather than assume anything).
     */
    private function verifyWithApi(string $txnid): ?GatewayVerification
    {
        $command = 'verify_payment';
        $hash    = hash('sha512', implode('|', [$this->merchantKey(), $command, $txnid, $this->salt()]));

        $response = $this->httpForm($this->serviceUrl(), [
            'key'     => $this->merchantKey(),
            'command' => $command,
            'var1'    => $txnid,
            'hash'    => $hash,
        ]);

        if ($response['error'] !== '' || $response['status'] >= 400 || $response['body'] === '') {
            Logger::error('PayU verify_payment call failed', ['txnid' => $txnid, 'status' => $response['status']]);

            return null;
        }

        $decoded = json_decode($response['body'], true);
        if (!is_array($decoded)) {
            Logger::error('PayU verify_payment returned non-JSON', ['txnid' => $txnid]);

            return null;
        }

        $record = $decoded['transaction_details'][$txnid] ?? null;
        if (!is_array($record)) {
            return GatewayVerification::notPaid(
                'unknown',
                'PayU has no record of this transaction. Nothing has been charged.',
                $this->invoiceIdFromReference($txnid),
                $txnid
            );
        }

        $status    = strtolower((string) ($record['status'] ?? ''));
        $amount    = round((float) ($record['amt'] ?? $record['amount'] ?? 0), 2);
        $mihpayid  = (string) ($record['mihpayid'] ?? $txnid);
        $invoiceId = (int) ($record['udf1'] ?? 0);
        if ($invoiceId <= 0) {
            $invoiceId = $this->resolveInvoiceId($txnid, $txnid);
        }

        $sanitised = [
            'txnid'    => $txnid,
            'mihpayid' => $mihpayid,
            'status'   => $status,
            'amount'   => $amount,
            'mode'     => (string) ($record['mode'] ?? ''),
        ];

        if ($status !== 'success') {
            $this->recordObservation(
                $invoiceId,
                'verification',
                $txnid,
                $mihpayid,
                $amount,
                (string) SettingService::get('billing.currency', 'INR'),
                $status,
                'PayU verify_payment reported ' . ($status !== '' ? $status : 'no status'),
                $sanitised
            );

            return GatewayVerification::notPaid(
                $status === 'pending' ? 'pending' : 'failed',
                $status === 'pending'
                    ? 'PayU is still processing this payment. The invoice updates automatically once it completes.'
                    : 'PayU reported that the payment did not succeed. Nothing has been charged.',
                $invoiceId,
                $mihpayid,
                'verify_payment',
                $sanitised
            );
        }

        if ($invoiceId <= 0) {
            return GatewayVerification::error(
                'This payment could not be matched to an invoice. Support has been notified with reference ' . $txnid . '.'
            );
        }

        $invoice = (new InvoiceRepository())->find($invoiceId);
        if ($invoice === null) {
            return GatewayVerification::error('The invoice for this payment no longer exists.');
        }

        $amountCheck = $this->verifyAmount($invoice, $amount);
        $this->recordObservation(
            $invoiceId,
            'payment',
            $txnid,
            $mihpayid,
            $amount,
            strtoupper((string) $invoice['currency']),
            'success',
            $amountCheck['ok'] ? 'Payment verified with PayU.' : $amountCheck['message'],
            $sanitised
        );

        return GatewayVerification::paid(
            $invoiceId,
            $mihpayid,
            $amount,
            strtoupper((string) $invoice['currency']),
            $amountCheck['ok'] ? 'Payment confirmed by PayU.' : 'Partial payment received. ' . $amountCheck['message'],
            'verify_payment',
            $sanitised
        );
    }

    /**
     * @param array<string,mixed> $fields
     */
    private function requestHash(array $fields): string
    {
        $sequence = [
            (string) $fields['key'],
            (string) $fields['txnid'],
            (string) $fields['amount'],
            (string) $fields['productinfo'],
            (string) $fields['firstname'],
            (string) $fields['email'],
            (string) $fields['udf1'],
            (string) $fields['udf2'],
            (string) $fields['udf3'],
            (string) $fields['udf4'],
            (string) $fields['udf5'],
            '', '', '', '', '',
            $this->salt(),
        ];

        return hash('sha512', implode('|', $sequence));
    }

    /**
     * Reverse hash. `additionalCharges`, when PayU adds it, is prefixed.
     *
     * @param array<string,mixed> $params
     */
    private function responseHash(array $params): string
    {
        $sequence = [
            $this->salt(),
            (string) ($params['status'] ?? ''),
            '', '', '', '', '',
            (string) ($params['udf5'] ?? ''),
            (string) ($params['udf4'] ?? ''),
            (string) ($params['udf3'] ?? ''),
            (string) ($params['udf2'] ?? ''),
            (string) ($params['udf1'] ?? ''),
            (string) ($params['email'] ?? ''),
            (string) ($params['firstname'] ?? ''),
            (string) ($params['productinfo'] ?? ''),
            (string) ($params['amount'] ?? ''),
            (string) ($params['txnid'] ?? ''),
            (string) ($params['key'] ?? ''),
        ];

        $hash = hash('sha512', implode('|', $sequence));

        $additional = (string) ($params['additionalCharges'] ?? '');
        if ($additional !== '') {
            $hash = hash('sha512', $additional . '|' . implode('|', $sequence));
        }

        return $hash;
    }

    private function clean(string $value): string
    {
        return substr((string) preg_replace('/[^A-Za-z0-9 .\'-]/', '', $value), 0, 60);
    }
}
