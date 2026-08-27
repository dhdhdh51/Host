<?php

declare(strict_types=1);

namespace Modules\Payments\Manual;

use App\Repositories\InvoiceRepository;
use App\Services\MailService;
use App\Services\SettingService;
use Modules\Payments\AbstractGateway;
use Modules\Payments\GatewayVerification;
use Modules\Payments\PaymentIntent;

/**
 * Bank transfer / offline payment.
 *
 * No money moves through the application: the customer is shown instructions
 * and can report a reference, which notifies staff. The invoice is only marked
 * paid when a human confirms the funds arrived (Admin -> Invoice -> Record
 * payment), so this path can never self-activate hosting.
 */
final class ManualGateway extends AbstractGateway
{
    public function key(): string
    {
        return 'manual';
    }

    public function label(): string
    {
        return (string) SettingService::get('payment.manual.label', 'Bank Transfer');
    }

    public function isConfigured(): bool
    {
        return trim((string) SettingService::get('payment.manual.instructions', '')) !== '';
    }

    public function initiatePayment(array $context): PaymentIntent
    {
        $invoice   = $context['invoice'];
        $reference = $this->makeReference((int) $invoice['id']);

        $this->recordInitiate(
            (int) $invoice['id'],
            (int) $invoice['user_id'],
            $reference,
            $reference,
            (float) $invoice['balance'],
            (string) $invoice['currency'],
            ['method' => 'manual']
        );

        $instructions = (string) SettingService::get(
            'payment.manual.instructions',
            'Contact support for payment instructions.'
        );

        return PaymentIntent::instructions($this->key(), $instructions, $reference);
    }

    /**
     * There is nothing to verify: an offline transfer is confirmed by staff.
     */
    public function verifyReturn(array $params): GatewayVerification
    {
        return GatewayVerification::notPaid(
            'pending',
            'Your payment reference has been recorded. We will activate your services once the transfer is confirmed.'
        );
    }

    public function handleWebhook(string $rawBody, array $headers): GatewayVerification
    {
        return GatewayVerification::ignore('manual', 'Manual payments have no webhook.');
    }

    /**
     * Customer reports that they made a transfer. Staff are emailed; no invoice
     * state changes.
     */
    public function reportTransfer(int $invoiceId, string $reference, string $note): bool
    {
        $invoices = new InvoiceRepository();
        $invoice  = $invoices->findDetailed($invoiceId);
        if ($invoice === null) {
            return false;
        }

        $this->recordObservation(
            $invoiceId,
            'verification',
            (string) ($invoice['invoice_number'] ?? ''),
            'REPORTED-' . substr(preg_replace('/[^A-Za-z0-9-]/', '', $reference) ?? '', 0, 40) . '-' . gmdate('YmdHis'),
            (float) $invoice['balance'],
            (string) $invoice['currency'],
            'reported',
            'Customer reported an offline transfer. Reference: ' . substr($reference, 0, 100),
            ['note' => substr($note, 0, 500)]
        );

        (new MailService())->sendToAdmin('admin_manual_payment', [
            'invoice_number' => (string) $invoice['invoice_number'],
            'customer_name'  => trim(((string) $invoice['first_name']) . ' ' . ((string) $invoice['last_name'])),
            'amount'         => money((float) $invoice['balance'], (string) $invoice['currency']),
            'reference'      => substr($reference, 0, 100),
            'admin_url'      => url('/admin/invoices/' . $invoiceId),
        ], 2);

        return true;
    }
}
