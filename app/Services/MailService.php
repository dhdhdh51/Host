<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Core\View;
use App\Repositories\EmailTemplateRepository;
use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;

/**
 * Transactional email: template rendering, queueing and SMTP delivery.
 *
 * Checkout and webhook paths always *queue* rather than send, so a slow or dead
 * SMTP server can never delay a payment confirmation or a provisioning job. The
 * email_queue cron drains the queue with bounded retries.
 */
final class MailService
{
    private EmailTemplateRepository $templates;

    public function __construct(?EmailTemplateRepository $templates = null)
    {
        $this->templates = $templates ?? new EmailTemplateRepository();
    }

    /**
     * Renders a template and queues (or sends) it to a customer.
     *
     * @param array<string,scalar|null> $vars
     */
    public function sendToCustomer(string $templateKey, int $userId, array $vars = [], int $priority = 5): bool
    {
        $user = Database::instance()->selectOne(
            'SELECT id, first_name, last_name, email FROM users WHERE id = ? LIMIT 1',
            [$userId]
        );
        if ($user === null) {
            Logger::warning('Email skipped: unknown recipient', ['template' => $templateKey, 'user_id' => $userId]);

            return false;
        }

        $name = trim(((string) $user['first_name']) . ' ' . ((string) $user['last_name']));

        return $this->sendTemplate(
            $templateKey,
            (string) $user['email'],
            $name,
            array_merge([
                'customer_name' => $name,
                'first_name'    => (string) $user['first_name'],
                'email'         => (string) $user['email'],
            ], $vars),
            (int) $user['id'],
            $priority
        );
    }

    /**
     * Sends an internal notification to the administrator address.
     *
     * @param array<string,scalar|null> $vars
     */
    public function sendToAdmin(string $templateKey, array $vars = [], int $priority = 3): bool
    {
        $to = (string) SettingService::get('email.admin_notify_to', '');
        if ($to === '') {
            $to = (string) SettingService::get('branding.support_email', '');
        }
        if ($to === '' || filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            Logger::warning('Admin notification skipped: no valid admin address configured', ['template' => $templateKey]);

            return false;
        }

        return $this->sendTemplate($templateKey, $to, 'Administrator', $vars, null, $priority);
    }

    /**
     * @param array<string,scalar|null> $vars
     */
    public function sendTemplate(
        string $templateKey,
        string $toEmail,
        string $toName,
        array $vars = [],
        ?int $userId = null,
        int $priority = 5
    ): bool {
        if (filter_var($toEmail, FILTER_VALIDATE_EMAIL) === false) {
            Logger::warning('Email skipped: invalid recipient address', ['template' => $templateKey]);

            return false;
        }

        $template = $this->templates->findByKey($templateKey);
        if ($template === null) {
            Logger::error('Email template missing', ['template' => $templateKey]);

            return false;
        }
        if ((int) $template['enabled'] !== 1) {
            Logger::debug('Email template disabled, skipping', ['template' => $templateKey]);

            return false;
        }

        $vars    = $this->withGlobalVars($vars);
        $subject = $this->replace((string) $template['subject'], $vars);
        $inner   = $this->replace((string) $template['body'], $vars);
        $html    = $this->wrap($subject, $inner);

        if ((bool) SettingService::get('email.queue_enabled', true)) {
            return $this->queue($toEmail, $toName, $subject, $html, $templateKey, $userId, $priority);
        }

        return $this->deliver($toEmail, $toName, $subject, $html);
    }

    /**
     * Adds a message to email_queue.
     */
    public function queue(
        string $toEmail,
        string $toName,
        string $subject,
        string $htmlBody,
        ?string $templateKey = null,
        ?int $userId = null,
        int $priority = 5
    ): bool {
        try {
            Database::instance()->insert('email_queue', [
                'to_email'     => $toEmail,
                'to_name'      => substr($toName, 0, 120),
                'cc'           => (string) SettingService::get('email.bcc', '') ?: null,
                'subject'      => substr($subject, 0, 255),
                'body'         => $htmlBody,
                'template_key' => $templateKey,
                'user_id'      => $userId,
                'status'       => 'queued',
                'priority'     => max(1, min(9, $priority)),
            ]);

            return true;
        } catch (\Throwable $e) {
            Logger::error('Failed to queue email', ['error' => $e->getMessage(), 'template' => $templateKey]);

            return false;
        }
    }

    /**
     * Drains the queue. Called by cron/email_queue.php.
     *
     * @return array{processed:int,sent:int,failed:int}
     */
    public function processQueue(int $batchSize = 25): array
    {
        $db      = Database::instance();
        $stats   = ['processed' => 0, 'sent' => 0, 'failed' => 0];
        $batch   = max(1, min(200, $batchSize));

        $rows = $db->select(
            'SELECT * FROM email_queue
             WHERE status = "queued" AND attempts < max_attempts
             ORDER BY priority ASC, id ASC
             LIMIT ' . $batch
        );

        foreach ($rows as $row) {
            $id = (int) $row['id'];

            // Claim the row so a second worker cannot send the same message.
            $claimed = $db->query(
                'UPDATE email_queue SET status = "sending", attempts = attempts + 1 WHERE id = ? AND status = "queued"',
                [$id]
            )->rowCount();
            if ($claimed !== 1) {
                continue;
            }

            $stats['processed']++;

            try {
                $ok = $this->deliver(
                    (string) $row['to_email'],
                    (string) ($row['to_name'] ?? ''),
                    (string) $row['subject'],
                    (string) $row['body'],
                    (string) ($row['cc'] ?? '')
                );
            } catch (\Throwable $e) {
                $ok = false;
                Logger::error('Email delivery threw', ['error' => $e->getMessage(), 'queue_id' => $id]);
            }

            if ($ok) {
                $db->query(
                    'UPDATE email_queue SET status = "sent", sent_at = UTC_TIMESTAMP(), last_error = NULL WHERE id = ?',
                    [$id]
                );
                $stats['sent']++;
            } else {
                $attempts    = (int) $row['attempts'] + 1;
                $maxAttempts = (int) $row['max_attempts'];
                $db->query(
                    'UPDATE email_queue SET status = ?, last_error = ? WHERE id = ?',
                    [$attempts >= $maxAttempts ? 'failed' : 'queued', substr($this->lastError, 0, 500), $id]
                );
                $stats['failed']++;
            }
        }

        return $stats;
    }

    private string $lastError = '';

    public function lastError(): string
    {
        return $this->lastError;
    }

    /**
     * Actually hands the message to SMTP / mail().
     */
    public function deliver(string $toEmail, string $toName, string $subject, string $htmlBody, string $bcc = ''): bool
    {
        $this->lastError = '';

        $fromEmail = (string) SettingService::get('smtp.from_email', '');
        $fromName  = (string) SettingService::get('smtp.from_name', (string) SettingService::get('branding.site_name', 'HostFlow'));

        if ($fromEmail === '' || filter_var($fromEmail, FILTER_VALIDATE_EMAIL) === false) {
            $this->lastError = 'No valid "from" address is configured under Settings -> Email.';
            Logger::error('Email not sent: from address missing');

            return false;
        }

        $mailer = new PHPMailer(true);

        try {
            $mailer->CharSet  = 'UTF-8';
            $mailer->Encoding = 'base64';
            $mailer->Timeout  = max(5, (int) SettingService::get('smtp.timeout', 20));

            if ((string) SettingService::get('smtp.mailer', 'smtp') === 'smtp') {
                $host = (string) SettingService::get('smtp.host', '');
                if ($host === '') {
                    $this->lastError = 'SMTP is selected but no SMTP host is configured.';

                    return false;
                }
                $mailer->isSMTP();
                $mailer->Host = $host;
                $mailer->Port = max(1, (int) SettingService::get('smtp.port', 587));

                $username = (string) SettingService::get('smtp.username', '');
                $password = (string) SettingService::get('smtp.password', '');
                if ($username !== '') {
                    $mailer->SMTPAuth = true;
                    $mailer->Username = $username;
                    $mailer->Password = $password;
                }

                $encryption = (string) SettingService::get('smtp.encryption', 'tls');
                if ($encryption === 'ssl') {
                    $mailer->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
                } elseif ($encryption === 'tls') {
                    $mailer->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                } else {
                    $mailer->SMTPSecure  = '';
                    $mailer->SMTPAutoTLS = false;
                }

                $mailer->SMTPDebug = 0;
            } else {
                $mailer->isMail();
            }

            $mailer->setFrom($fromEmail, $fromName);
            $mailer->addAddress($toEmail, $toName !== '' ? $toName : $toEmail);

            $replyTo = (string) SettingService::get('branding.support_email', '');
            if ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL) !== false) {
                $mailer->addReplyTo($replyTo, $fromName);
            }

            foreach (array_filter(array_map('trim', explode(',', $bcc))) as $bccAddress) {
                if (filter_var($bccAddress, FILTER_VALIDATE_EMAIL) !== false) {
                    $mailer->addBCC($bccAddress);
                }
            }

            $mailer->isHTML(true);
            $mailer->Subject = $subject;
            $mailer->Body    = $htmlBody;
            $mailer->AltBody = $this->toPlainText($htmlBody);

            $mailer->send();

            return true;
        } catch (PHPMailerException $e) {
            $this->lastError = $mailer->ErrorInfo !== '' ? $mailer->ErrorInfo : $e->getMessage();
            Logger::error('Email delivery failed', ['error' => $this->lastError, 'to' => $toEmail]);

            return false;
        } catch (\Throwable $e) {
            $this->lastError = $e->getMessage();
            Logger::error('Email delivery error', ['error' => $this->lastError]);

            return false;
        }
    }

    /**
     * Sends a test message from the settings screen.
     *
     * @return array{success:bool,message:string}
     */
    public function sendTest(string $toEmail): array
    {
        $brand = (string) SettingService::get('branding.site_name', 'HostFlow');
        $html  = $this->wrap(
            'SMTP test',
            '<h2>SMTP test successful</h2><p>This message confirms that ' . e($brand)
            . ' can deliver email with the current settings.</p>'
        );

        if ($this->deliver($toEmail, 'Administrator', '[' . $brand . '] SMTP test', $html)) {
            return ['success' => true, 'message' => 'Test email sent to ' . $toEmail . '.'];
        }

        return [
            'success' => false,
            'message' => 'Test email failed: ' . ($this->lastError !== '' ? $this->lastError : 'unknown error') . '.',
        ];
    }

    // -----------------------------------------------------------------------
    // Rendering
    // -----------------------------------------------------------------------

    /**
     * @param  array<string,scalar|null> $vars
     * @return array<string,scalar|null>
     */
    private function withGlobalVars(array $vars): array
    {
        return array_merge([
            'brand_name'      => (string) SettingService::get('branding.site_name', 'HostFlow'),
            'company_name'    => (string) SettingService::get('branding.company_name', ''),
            'support_email'   => (string) SettingService::get('branding.support_email', ''),
            'support_phone'   => (string) SettingService::get('branding.support_phone', ''),
            'client_area_url' => url('/client'),
            'site_url'        => url('/'),
            'year'            => date('Y'),
        ], $vars);
    }

    /**
     * Replaces {{variables}}. Values are HTML escaped unless the variable name
     * ends in `_html`/`_table`, which templates use for pre-rendered blocks.
     *
     * @param array<string,scalar|null> $vars
     */
    private function replace(string $content, array $vars): string
    {
        $replacements = [];
        foreach ($vars as $key => $value) {
            $raw = (string) ($value ?? '');
            $safe = (str_ends_with($key, '_html') || str_ends_with($key, '_table'))
                ? $raw
                : htmlspecialchars($raw, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

            $replacements['{{' . $key . '}}'] = $safe;
        }

        $rendered = strtr($content, $replacements);

        // Any variable the caller did not supply is removed rather than shown raw.
        return (string) preg_replace('/\{\{[a-z0-9_]+\}\}/i', '', $rendered);
    }

    private function wrap(string $subject, string $innerHtml): string
    {
        try {
            return View::render('emails/layout', [
                'subject'      => $subject,
                'contentHtml'  => $innerHtml,
                'brandName'    => (string) SettingService::get('branding.site_name', 'HostFlow'),
                'brandLogo'    => (string) SettingService::get('branding.logo', ''),
                'supportEmail' => (string) SettingService::get('branding.support_email', ''),
                'footerText'   => (string) SettingService::get('branding.footer_text', ''),
                'siteUrl'      => url('/'),
            ]);
        } catch (\Throwable $e) {
            Logger::warning('Email layout render failed, sending bare body', ['error' => $e->getMessage()]);

            return '<!doctype html><html><body>' . $innerHtml . '</body></html>';
        }
    }

    private function toPlainText(string $html): string
    {
        $text = preg_replace('/<(br|\/p|\/div|\/tr|\/h[1-6])[^>]*>/i', "\n", $html) ?? $html;
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $text = (string) preg_replace("/\n{3,}/", "\n\n", $text);

        return trim($text);
    }

    /**
     * Builds the small HTML table used by invoice emails.
     *
     * @param list<array<string,mixed>> $items
     */
    public static function itemsTable(array $items, string $currency): string
    {
        if ($items === []) {
            return '';
        }

        $rows = '';
        foreach ($items as $item) {
            $rows .= '<tr><td>' . e((string) $item['description']) . '</td><td style="text-align:right">'
                . e(money((float) $item['total'], $currency)) . '</td></tr>';
        }

        return '<table class="data" style="width:100%"><tbody>' . $rows . '</tbody></table>';
    }
}
