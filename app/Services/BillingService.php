<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Repositories\InvoiceRepository;
use App\Repositories\ServiceRepository;
use App\Repositories\UserRepository;

/**
 * Billing automation: renewal invoices, reminders, overdue flags, suspension and
 * termination. Driven by cron, never by a web request.
 *
 * Every timing is configurable (Settings -> Automation); nothing is hardcoded.
 * Every step is idempotent, so running a job twice - or having two overlapping
 * cron runs - cannot double-invoice or double-suspend.
 */
final class BillingService
{
    private Database $db;

    private ServiceRepository $services;

    private InvoiceRepository $invoices;

    private UserRepository $users;

    private InvoiceService $invoiceService;

    private PricingService $pricing;

    private ProvisioningService $provisioning;

    private MailService $mailer;

    public function __construct(
        ?Database $db = null,
        ?ServiceRepository $services = null,
        ?InvoiceRepository $invoices = null,
        ?UserRepository $users = null,
        ?InvoiceService $invoiceService = null,
        ?PricingService $pricing = null,
        ?ProvisioningService $provisioning = null,
        ?MailService $mailer = null
    ) {
        $this->db             = $db ?? Database::instance();
        $this->services       = $services ?? new ServiceRepository();
        $this->invoices       = $invoices ?? new InvoiceRepository();
        $this->users          = $users ?? new UserRepository();
        $this->invoiceService = $invoiceService ?? new InvoiceService();
        $this->pricing        = $pricing ?? new PricingService();
        $this->provisioning   = $provisioning ?? new ProvisioningService();
        $this->mailer         = $mailer ?? new MailService();
    }

    /**
     * Generates renewal invoices for services approaching their due date.
     *
     * @return array{processed:int,failed:int,messages:list<string>}
     */
    public function generateRenewalInvoices(): array
    {
        $daysAhead = max(0, (int) SettingService::get('automation.renewal_invoice_days', 10));
        $stats     = ['processed' => 0, 'failed' => 0, 'messages' => []];

        foreach ($this->services->dueForRenewalInvoice($daysAhead) as $service) {
            try {
                $customer = $this->db->selectOne(
                    'SELECT country, state FROM customer_profiles WHERE user_id = ? LIMIT 1',
                    [(int) $service['user_id']]
                );

                $quote = $this->pricing->quoteRenewal($service, $customer);
                if ($quote['total'] <= 0) {
                    $stats['messages'][] = sprintf(
                        'Skipped %s: renewal amount resolved to zero (check product pricing).',
                        (string) $service['domain']
                    );
                    continue;
                }

                $invoiceId = $this->invoiceService->createRenewal($service, $quote);
                $invoice   = $this->invoices->find($invoiceId);
                if ($invoice !== null) {
                    $this->invoiceService->notifyCreated($invoice, $this->mailer);
                }

                AuditLogger::system(
                    'invoice.renewal_created',
                    'billing',
                    sprintf(
                        'Renewal invoice %s created for %s (%s)',
                        (string) ($invoice['invoice_number'] ?? $invoiceId),
                        (string) $service['domain'],
                        money($quote['total'])
                    ),
                    'invoice',
                    $invoiceId
                );
                AuditLogger::service(
                    (int) $service['id'],
                    'renewal.invoiced',
                    'info',
                    sprintf('Renewal invoice generated for %s (due %s).', money($quote['total']), (string) $service['next_due_date'])
                );

                $stats['processed']++;
                $stats['messages'][] = sprintf('Invoiced renewal for %s (%s).', (string) $service['domain'], money($quote['total']));
            } catch (\Throwable $e) {
                $stats['failed']++;
                $stats['messages'][] = sprintf('Failed to invoice %s: %s', (string) $service['domain'], $e->getMessage());
                Logger::error('Renewal invoice generation failed', [
                    'service_id' => (int) $service['id'],
                    'error'      => $e->getMessage(),
                ]);
            }
        }

        return $stats;
    }

    /**
     * Sends the configured reminder sequence (e.g. 7, 3 and 1 days before due).
     *
     * `invoices.reminders_sent` acts as the counter: reminder N is only sent
     * when fewer than N reminders have gone out, so re-running is harmless.
     *
     * @return array{processed:int,failed:int,messages:list<string>}
     */
    public function sendReminders(): array
    {
        $stats    = ['processed' => 0, 'failed' => 0, 'messages' => []];
        $schedule = $this->reminderSchedule();

        foreach ($schedule as $index => $daysBefore) {
            $reminderNumber = $index + 1;

            foreach ($this->invoices->dueForReminder($daysBefore, $reminderNumber) as $invoice) {
                try {
                    $sent = $this->mailer->sendToCustomer('invoice_reminder', (int) $invoice['user_id'], [
                        'invoice_number' => (string) $invoice['invoice_number'],
                        'amount'         => money((float) $invoice['balance'], (string) $invoice['currency']),
                        'due_date'       => format_date((string) $invoice['due_date']),
                        'days_until_due' => $daysBefore === 1 ? '1 day' : $daysBefore . ' days',
                        'invoice_url'    => url('/client/invoices/' . (int) $invoice['id']),
                    ], 4);

                    if ($sent) {
                        $this->invoices->incrementReminder((int) $invoice['id']);
                        $stats['processed']++;
                        $stats['messages'][] = sprintf(
                            'Reminder %d sent for %s (due in %d day(s)).',
                            $reminderNumber,
                            (string) $invoice['invoice_number'],
                            $daysBefore
                        );
                    } else {
                        $stats['failed']++;
                    }
                } catch (\Throwable $e) {
                    $stats['failed']++;
                    Logger::error('Reminder failed', ['invoice_id' => (int) $invoice['id'], 'error' => $e->getMessage()]);
                }
            }
        }

        return $stats;
    }

    /**
     * Flags overdue invoices and sends the overdue notice once.
     *
     * @return array{processed:int,failed:int,messages:list<string>}
     */
    public function flagOverdue(): array
    {
        $days       = max(0, (int) SettingService::get('automation.overdue_days', 1));
        $suspendDay = max(0, (int) SettingService::get('automation.suspend_days', 5));
        $stats      = ['processed' => 0, 'failed' => 0, 'messages' => []];

        foreach ($this->invoices->dueForOverdueFlag($days) as $invoice) {
            try {
                $this->invoices->markOverdue((int) $invoice['id']);

                if ((int) $invoice['overdue_notified'] === 0) {
                    $this->mailer->sendToCustomer('invoice_overdue', (int) $invoice['user_id'], [
                        'invoice_number' => (string) $invoice['invoice_number'],
                        'amount'         => money((float) $invoice['balance'], (string) $invoice['currency']),
                        'due_date'       => format_date((string) $invoice['due_date']),
                        'suspend_date'   => format_date(gmdate(
                            'Y-m-d',
                            strtotime((string) $invoice['due_date'] . ' +' . $suspendDay . ' days') ?: time()
                        )),
                        'invoice_url'    => url('/client/invoices/' . (int) $invoice['id']),
                    ], 3);

                    $this->db->update(
                        'invoices',
                        ['overdue_notified' => 1],
                        'id = :iid',
                        ['iid' => (int) $invoice['id']]
                    );
                }

                $this->applyLateFee($invoice);

                $stats['processed']++;
            } catch (\Throwable $e) {
                $stats['failed']++;
                Logger::error('Overdue processing failed', ['invoice_id' => (int) $invoice['id'], 'error' => $e->getMessage()]);
            }
        }

        if ($stats['processed'] > 0) {
            $stats['messages'][] = sprintf('%d invoice(s) marked overdue.', $stats['processed']);
        }

        return $stats;
    }

    /**
     * Queues suspension for services whose invoice is past the grace period.
     *
     * @return array{processed:int,failed:int,messages:list<string>}
     */
    public function suspendOverdue(): array
    {
        $stats = ['processed' => 0, 'failed' => 0, 'messages' => []];

        if (!(bool) SettingService::get('automation.auto_suspend', true)) {
            $stats['messages'][] = 'Automatic suspension is disabled in settings.';

            return $stats;
        }

        $days = max(0, (int) SettingService::get('automation.suspend_days', 5))
            + max(0, (int) SettingService::get('automation.grace_period_days', 0));

        foreach ($this->services->dueForSuspension($days) as $service) {
            try {
                $reference = 'invoice-' . (int) $service['invoice_id'];
                $jobId     = $this->provisioning->enqueueAction('suspend', (int) $service['id'], $reference, 3);

                if ($jobId > 0) {
                    $this->db->update(
                        'provisioning_jobs',
                        [
                            'payload' => json_encode([
                                'domain' => (string) $service['domain'],
                                'reason' => 'Invoice ' . (string) $service['invoice_number'] . ' overdue since '
                                    . format_date((string) $service['due_date']),
                            ], JSON_UNESCAPED_SLASHES),
                        ],
                        'id = :jid',
                        ['jid' => $jobId]
                    );

                    $stats['processed']++;
                    $stats['messages'][] = sprintf(
                        'Queued suspension for %s (invoice %s).',
                        (string) $service['domain'],
                        (string) $service['invoice_number']
                    );
                    AuditLogger::system(
                        'service.suspend_queued',
                        'billing',
                        sprintf(
                            'Suspension queued for %s: invoice %s overdue by more than %d day(s)',
                            (string) $service['domain'],
                            (string) $service['invoice_number'],
                            $days
                        ),
                        'service',
                        (int) $service['id']
                    );
                }
            } catch (\Throwable $e) {
                $stats['failed']++;
                Logger::error('Suspension queueing failed', ['service_id' => (int) $service['id'], 'error' => $e->getMessage()]);
            }
        }

        return $stats;
    }

    /**
     * Queues termination for long-overdue suspended services.
     *
     * Disabled by default because termination destroys customer data.
     *
     * @return array{processed:int,failed:int,messages:list<string>}
     */
    public function terminateOverdue(): array
    {
        $stats = ['processed' => 0, 'failed' => 0, 'messages' => []];

        if (!(bool) SettingService::get('automation.auto_terminate', false)) {
            $stats['messages'][] = 'Automatic termination is disabled in settings (recommended default).';

            return $stats;
        }

        $days = max(1, (int) SettingService::get('automation.terminate_days', 15));

        foreach ($this->services->dueForTermination($days) as $service) {
            try {
                $jobId = $this->provisioning->enqueueAction(
                    'terminate',
                    (int) $service['id'],
                    'invoice-' . (int) $service['invoice_id'],
                    4
                );

                if ($jobId > 0) {
                    $this->db->update(
                        'services',
                        [
                            'cancellation_reason' => substr(
                                'Terminated automatically: invoice ' . (string) $service['invoice_number']
                                . ' unpaid for more than ' . $days . ' days',
                                0,
                                255
                            ),
                        ],
                        'id = :sid',
                        ['sid' => (int) $service['id']]
                    );

                    $stats['processed']++;
                    $stats['messages'][] = sprintf('Queued termination for %s.', (string) $service['domain']);
                    AuditLogger::system(
                        'service.terminate_queued',
                        'billing',
                        sprintf(
                            'Termination queued for %s after %d days of non-payment (invoice %s)',
                            (string) $service['domain'],
                            $days,
                            (string) $service['invoice_number']
                        ),
                        'service',
                        (int) $service['id']
                    );
                }
            } catch (\Throwable $e) {
                $stats['failed']++;
                Logger::error('Termination queueing failed', ['service_id' => (int) $service['id'], 'error' => $e->getMessage()]);
            }
        }

        return $stats;
    }

    /**
     * Expiry warnings and other customer-facing notices.
     *
     * @return array{processed:int,failed:int,messages:list<string>}
     */
    public function sendExpiryNotices(): array
    {
        $stats = ['processed' => 0, 'failed' => 0, 'messages' => []];
        $days  = max(0, (int) SettingService::get('automation.expiry_notice_days', 7));

        if ($days <= 0) {
            return $stats;
        }

        foreach ($this->services->expiringWithin($days) as $service) {
            try {
                $this->mailer->sendToCustomer('service_expiring', (int) $service['user_id'], [
                    'service_domain' => (string) $service['domain'],
                    'next_due_date'  => format_date((string) $service['next_due_date']),
                    'amount'         => money((float) $service['amount'], (string) $service['currency']),
                    'service_url'    => url('/client/services/' . (int) $service['id']),
                ], 5);

                NotificationService::push(
                    (int) $service['user_id'],
                    NotificationService::SERVICE_EXPIRING,
                    'Renewal due for ' . (string) $service['domain'],
                    'Renews on ' . format_date((string) $service['next_due_date']) . '.',
                    '/client/services/' . (int) $service['id']
                );

                $stats['processed']++;
            } catch (\Throwable $e) {
                $stats['failed']++;
                Logger::error('Expiry notice failed', ['service_id' => (int) $service['id'], 'error' => $e->getMessage()]);
            }
        }

        if ($stats['processed'] > 0) {
            $stats['messages'][] = sprintf('%d expiry notice(s) sent.', $stats['processed']);
        }

        return $stats;
    }

    /**
     * Marks services past their due date as expired where they are one-time or
     * auto-renew is off, so reporting reflects reality.
     */
    public function closeExpiredServices(): int
    {
        return $this->db->query(
            'UPDATE services
             SET status = "cancelled", cancelled_at = UTC_TIMESTAMP(),
                 cancellation_reason = "Term ended and auto renewal is disabled"
             WHERE status = "active" AND auto_renew = 0
               AND next_due_date IS NOT NULL AND next_due_date < UTC_DATE()
               AND provisioning_status <> "completed"'
        )->rowCount();
    }

    /**
     * @return list<int> days before the due date, ascending index order
     */
    public function reminderSchedule(): array
    {
        $raw  = (string) SettingService::get('automation.reminder_days', '7,3,1');
        $days = [];
        foreach (explode(',', $raw) as $value) {
            $value = (int) trim($value);
            if ($value >= 0) {
                $days[] = $value;
            }
        }
        // Descending: the first reminder is the earliest one.
        rsort($days);

        return array_values(array_unique($days));
    }

    /**
     * @param array<string,mixed> $invoice
     */
    private function applyLateFee(array $invoice): void
    {
        if (!(bool) SettingService::get('billing.late_fee_enabled', false)) {
            return;
        }
        $fee = round((float) SettingService::get('billing.late_fee_amount', 0), 2);
        if ($fee <= 0) {
            return;
        }

        $already = (int) $this->db->scalar(
            'SELECT COUNT(*) FROM invoice_items WHERE invoice_id = ? AND type = "late_fee"',
            [(int) $invoice['id']]
        );
        if ($already > 0) {
            return;
        }

        $this->db->transaction(function () use ($invoice, $fee): void {
            $this->db->insert('invoice_items', [
                'invoice_id'  => (int) $invoice['id'],
                'type'        => 'late_fee',
                'description' => 'Late payment fee',
                'quantity'    => 1,
                'unit_amount' => number_format($fee, 2, '.', ''),
                'total'       => number_format($fee, 2, '.', ''),
            ]);

            $this->db->query(
                'UPDATE invoices SET subtotal = subtotal + ?, total = total + ?, balance = balance + ? WHERE id = ?',
                [
                    number_format($fee, 2, '.', ''),
                    number_format($fee, 2, '.', ''),
                    number_format($fee, 2, '.', ''),
                    (int) $invoice['id'],
                ]
            );
        });

        AuditLogger::system(
            'invoice.late_fee',
            'billing',
            sprintf('Late fee of %s added to invoice %s', money($fee), (string) $invoice['invoice_number']),
            'invoice',
            (int) $invoice['id']
        );
    }
}
