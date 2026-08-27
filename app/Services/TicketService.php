<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Request;
use App\Repositories\TicketRepository;

/**
 * Support tickets, replies and attachment handling.
 *
 * Attachment validation is deliberately strict: extension allow-list, MIME
 * sniffing with finfo, size cap, random storage names outside the web root, and
 * downloads served through a controller that checks ownership.
 */
final class TicketService
{
    private Database $db;

    private TicketRepository $tickets;

    private MailService $mailer;

    public function __construct(?Database $db = null, ?TicketRepository $tickets = null, ?MailService $mailer = null)
    {
        $this->db      = $db ?? Database::instance();
        $this->tickets = $tickets ?? new TicketRepository();
        $this->mailer  = $mailer ?? new MailService();
    }

    /**
     * @param list<array<string,mixed>> $files entries from Request::fileList()
     * @return array{success:bool,message:string,ticket_id:int,warnings:list<string>}
     */
    public function create(
        int $userId,
        string $subject,
        string $message,
        int $departmentId,
        string $priority,
        ?int $serviceId,
        array $files = []
    ): array {
        $subject = trim($subject);
        $message = trim($message);

        if ($subject === '' || $message === '') {
            return $this->fail('A subject and a message are both required.');
        }
        if (!in_array($priority, ['low', 'medium', 'high', 'urgent'], true)) {
            $priority = 'medium';
        }

        // A customer may only attach a ticket to their own service.
        if ($serviceId !== null && $serviceId > 0) {
            $owns = (int) $this->db->scalar(
                'SELECT COUNT(*) FROM services WHERE id = ? AND user_id = ?',
                [$serviceId, $userId]
            );
            if ($owns === 0) {
                $serviceId = null;
            }
        } else {
            $serviceId = null;
        }

        $department = $departmentId > 0
            ? $this->db->selectOne('SELECT * FROM ticket_departments WHERE id = ? AND status = "active"', [$departmentId])
            : null;

        $ticketNumber = $this->nextTicketNumber();
        $warnings     = [];

        $ticketId = $this->db->transaction(function () use (
            $userId,
            $subject,
            $message,
            $department,
            $priority,
            $serviceId,
            $ticketNumber,
            $files,
            &$warnings
        ): int {
            $ticketId = $this->db->insert('tickets', [
                'ticket_number' => $ticketNumber,
                'user_id'       => $userId,
                'department_id' => $department !== null ? (int) $department['id'] : null,
                'service_id'    => $serviceId,
                'subject'       => substr($subject, 0, 190),
                'priority'      => $priority,
                'status'        => 'open',
                'assigned_to'   => $department !== null && $department['auto_assign_to'] !== null
                    ? (int) $department['auto_assign_to']
                    : null,
                'last_reply_at' => gmdate('Y-m-d H:i:s'),
                'last_reply_by' => 'customer',
            ]);

            $messageId = $this->tickets->addMessage([
                'ticket_id'   => $ticketId,
                'user_id'     => $userId,
                'author_type' => 'customer',
                'message'     => $message,
                'ip_address'  => Request::clientIp(),
            ]);

            $warnings = $this->storeAttachments($files, $ticketId, $messageId);

            return $ticketId;
        });

        $this->notifyCreated($ticketId, $userId, $ticketNumber, $subject, $message, $department);

        AuditLogger::log(
            'ticket.created',
            'support',
            sprintf('Ticket %s opened: %s', $ticketNumber, substr($subject, 0, 120)),
            'ticket',
            $ticketId,
            $userId
        );

        return [
            'success'   => true,
            'message'   => 'Ticket ' . $ticketNumber . ' has been opened.',
            'ticket_id' => $ticketId,
            'warnings'  => $warnings,
        ];
    }

    /**
     * @param list<array<string,mixed>> $files
     * @return array{success:bool,message:string,ticket_id:int,warnings:list<string>}
     */
    public function reply(
        int $ticketId,
        int $authorId,
        string $message,
        bool $isStaff,
        bool $internal = false,
        array $files = [],
        bool $closeAfter = false
    ): array {
        $message = trim($message);
        if ($message === '') {
            return $this->fail('Write a message before sending.');
        }

        $ticket = $this->tickets->find($ticketId);
        if ($ticket === null) {
            return $this->fail('That ticket no longer exists.');
        }
        if (!$isStaff && (int) $ticket['user_id'] !== $authorId) {
            return $this->fail('That ticket could not be found.');
        }
        if (!$isStaff && (string) $ticket['status'] === 'closed') {
            return $this->fail('This ticket is closed. Please open a new ticket so it reaches the right team.');
        }

        $internal = $isStaff && $internal;
        $warnings = [];

        $this->db->transaction(function () use ($ticketId, $authorId, $message, $isStaff, $internal, $files, $closeAfter, &$warnings): void {
            $messageId = $this->tickets->addMessage([
                'ticket_id'   => $ticketId,
                'user_id'     => $authorId,
                'author_type' => $isStaff ? 'staff' : 'customer',
                'message'     => $message,
                'is_internal' => $internal ? 1 : 0,
                'ip_address'  => Request::clientIp(),
            ]);

            $warnings = $this->storeAttachments($files, $ticketId, $messageId);

            // Internal notes must not change the customer-visible state.
            if (!$internal) {
                $status = $isStaff ? ($closeAfter ? 'closed' : 'staff_reply') : 'customer_reply';
                $this->tickets->touchReply($ticketId, $status, $isStaff ? 'staff' : 'customer');
            }
        });

        if (!$internal) {
            $this->notifyReply($ticketId, $isStaff, $message, $authorId);
        }

        AuditLogger::log(
            'ticket.reply',
            'support',
            sprintf('Reply added to ticket %s%s', (string) $ticket['ticket_number'], $internal ? ' (internal note)' : ''),
            'ticket',
            $ticketId,
            $authorId
        );

        return [
            'success'   => true,
            'message'   => $internal ? 'Internal note saved.' : 'Your reply has been sent.',
            'ticket_id' => $ticketId,
            'warnings'  => $warnings,
        ];
    }

    /**
     * @return array{success:bool,message:string}
     */
    public function close(int $ticketId, int $actorId, bool $isStaff): array
    {
        $ticket = $this->tickets->find($ticketId);
        if ($ticket === null) {
            return ['success' => false, 'message' => 'That ticket no longer exists.'];
        }
        if (!$isStaff && (int) $ticket['user_id'] !== $actorId) {
            return ['success' => false, 'message' => 'That ticket could not be found.'];
        }
        if ((string) $ticket['status'] === 'closed') {
            return ['success' => false, 'message' => 'That ticket is already closed.'];
        }

        $this->tickets->update($ticketId, [
            'status'    => 'closed',
            'closed_at' => gmdate('Y-m-d H:i:s'),
        ]);

        $this->tickets->addMessage([
            'ticket_id'   => $ticketId,
            'user_id'     => $actorId,
            'author_type' => 'system',
            'author_name' => 'System',
            'message'     => 'Ticket closed by ' . ($isStaff ? 'support staff' : 'the customer') . '.',
        ]);

        AuditLogger::log(
            'ticket.closed',
            'support',
            sprintf('Ticket %s closed', (string) $ticket['ticket_number']),
            'ticket',
            $ticketId,
            $actorId
        );

        return ['success' => true, 'message' => 'Ticket closed.'];
    }

    /**
     * @return array{success:bool,message:string}
     */
    public function assign(int $ticketId, ?int $staffId): array
    {
        $ticket = $this->tickets->find($ticketId);
        if ($ticket === null) {
            return ['success' => false, 'message' => 'That ticket no longer exists.'];
        }

        if ($staffId !== null && $staffId > 0) {
            $staff = $this->db->selectOne(
                'SELECT id, first_name, last_name FROM users WHERE id = ? AND type IN ("admin","staff")',
                [$staffId]
            );
            if ($staff === null) {
                return ['success' => false, 'message' => 'That staff member does not exist.'];
            }
            $name = trim(((string) $staff['first_name']) . ' ' . ((string) $staff['last_name']));
        } else {
            $staffId = null;
            $name    = 'nobody';
        }

        $this->tickets->update($ticketId, ['assigned_to' => $staffId]);

        AuditLogger::log(
            'ticket.assigned',
            'support',
            sprintf('Ticket %s assigned to %s', (string) $ticket['ticket_number'], $name),
            'ticket',
            $ticketId
        );

        return ['success' => true, 'message' => 'Ticket assigned to ' . $name . '.'];
    }

    /**
     * @return array{success:bool,message:string}
     */
    public function setPriority(int $ticketId, string $priority): array
    {
        if (!in_array($priority, ['low', 'medium', 'high', 'urgent'], true)) {
            return ['success' => false, 'message' => 'Unknown priority.'];
        }
        $this->tickets->update($ticketId, ['priority' => $priority]);

        return ['success' => true, 'message' => 'Priority set to ' . $priority . '.'];
    }

    /**
     * Closes tickets the customer never came back to. Called by cron.
     */
    public function autoCloseStale(): int
    {
        $days = (int) SettingService::get('support.auto_close_days', 7);
        if ($days <= 0) {
            return 0;
        }

        $closed = 0;
        foreach ($this->tickets->staleAnswered($days) as $ticket) {
            $this->tickets->update((int) $ticket['id'], [
                'status'    => 'closed',
                'closed_at' => gmdate('Y-m-d H:i:s'),
            ]);
            $this->tickets->addMessage([
                'ticket_id'   => (int) $ticket['id'],
                'author_type' => 'system',
                'author_name' => 'System',
                'message'     => sprintf('Closed automatically after %d days without a reply.', $days),
            ]);
            $closed++;
        }

        return $closed;
    }

    public function nextTicketNumber(): string
    {
        $prefix = (string) SettingService::get('billing.ticket_prefix', 'TKT-');

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $candidate = $prefix . gmdate('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
            if ($this->tickets->findBy('ticket_number', $candidate) === null) {
                return $candidate;
            }
        }

        return $prefix . gmdate('ymdHis');
    }

    // -----------------------------------------------------------------------
    // Attachments
    // -----------------------------------------------------------------------

    /**
     * Validates and stores uploads. Returns human warnings for rejected files
     * rather than failing the whole reply.
     *
     * @param  list<array<string,mixed>> $files
     * @return list<string>
     */
    private function storeAttachments(array $files, int $ticketId, int $messageId): array
    {
        $warnings = [];

        if (!(bool) SettingService::get('support.attachments_enabled', true)) {
            return $files === [] ? [] : ['Attachments are disabled, so your files were not uploaded.'];
        }

        $maxFiles = max(0, (int) SettingService::get('support.max_attachments', 3));
        $maxBytes = max(1, (int) SettingService::get('security.max_upload_mb', 5)) * 1024 * 1024;
        $allowed  = $this->allowedExtensions();

        $stored = 0;
        foreach ($files as $file) {
            if ($stored >= $maxFiles) {
                $warnings[] = sprintf('Only the first %d attachment(s) were saved.', $maxFiles);
                break;
            }

            $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($error === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ($error !== UPLOAD_ERR_OK) {
                $warnings[] = 'One file could not be uploaded (' . $this->uploadErrorText($error) . ').';
                continue;
            }

            $tmp      = (string) ($file['tmp_name'] ?? '');
            $original = (string) ($file['name'] ?? 'file');
            $size     = (int) ($file['size'] ?? 0);

            if ($tmp === '' || !is_uploaded_file($tmp)) {
                $warnings[] = 'A file was rejected because it was not a valid upload.';
                continue;
            }
            if ($size <= 0 || $size > $maxBytes) {
                $warnings[] = sprintf(
                    '%s was rejected: files must be between 1 byte and %d MB.',
                    $this->safeName($original),
                    (int) ($maxBytes / 1024 / 1024)
                );
                continue;
            }

            $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
            if ($extension === '' || !in_array($extension, $allowed, true)) {
                $warnings[] = sprintf(
                    '%s was rejected: only %s files are accepted.',
                    $this->safeName($original),
                    implode(', ', $allowed)
                );
                continue;
            }

            $mime = $this->detectMime($tmp);
            if (!$this->mimeMatchesExtension($mime, $extension)) {
                $warnings[] = sprintf(
                    '%s was rejected because its contents do not match its file extension.',
                    $this->safeName($original)
                );
                continue;
            }

            $storedName = bin2hex(random_bytes(16)) . '.' . $extension;
            $directory  = storage_path('uploads/tickets/' . gmdate('Y/m'));
            if (!is_dir($directory) && !@mkdir($directory, 0755, true)) {
                $warnings[] = 'Attachments could not be saved because the upload directory is not writable.';
                Logger::error('Attachment directory not writable', ['path' => $directory]);
                break;
            }

            $target = $directory . '/' . $storedName;
            if (!@move_uploaded_file($tmp, $target)) {
                $warnings[] = sprintf('%s could not be saved.', $this->safeName($original));
                continue;
            }
            @chmod($target, 0640);

            $this->tickets->addAttachment([
                'message_id'  => $messageId,
                'ticket_id'   => $ticketId,
                'filename'    => substr($this->safeName($original), 0, 190),
                'stored_name' => gmdate('Y/m') . '/' . $storedName,
                'mime_type'   => $mime,
                'size_bytes'  => $size,
            ]);

            $stored++;
        }

        return $warnings;
    }

    /** @return list<string> */
    private function allowedExtensions(): array
    {
        $raw     = (string) SettingService::get('security.allowed_upload_ext', 'png,jpg,jpeg,gif,pdf,txt,log,zip');
        $allowed = [];
        foreach (explode(',', strtolower($raw)) as $extension) {
            $extension = trim($extension, " \t.");
            if ($extension !== '' && preg_match('/^[a-z0-9]{1,8}$/', $extension) === 1) {
                $allowed[] = $extension;
            }
        }

        return $allowed === [] ? ['png', 'jpg', 'jpeg', 'pdf', 'txt'] : array_values(array_unique($allowed));
    }

    private function detectMime(string $path): string
    {
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $mime = finfo_file($finfo, $path);
                finfo_close($finfo);
                if (is_string($mime) && $mime !== '') {
                    return $mime;
                }
            }
        }

        return 'application/octet-stream';
    }

    /**
     * Cross-checks sniffed MIME against the claimed extension so a .png that is
     * really a PHP script is rejected.
     */
    private function mimeMatchesExtension(string $mime, string $extension): bool
    {
        $map = [
            'png'  => ['image/png'],
            'jpg'  => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'gif'  => ['image/gif'],
            'webp' => ['image/webp'],
            'pdf'  => ['application/pdf'],
            'txt'  => ['text/plain', 'application/octet-stream'],
            'log'  => ['text/plain', 'application/octet-stream'],
            'csv'  => ['text/plain', 'text/csv', 'application/csv'],
            'zip'  => ['application/zip', 'application/x-zip-compressed', 'application/octet-stream'],
        ];

        if (!isset($map[$extension])) {
            // Unknown-but-allowed extension: require a non-executable type.
            return !str_contains($mime, 'php') && !str_contains($mime, 'x-httpd');
        }

        return in_array($mime, $map[$extension], true);
    }

    private function safeName(string $name): string
    {
        $name = basename($name);

        return (string) preg_replace('/[^A-Za-z0-9._ -]/', '_', $name);
    }

    private function uploadErrorText(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'the file is too large',
            UPLOAD_ERR_PARTIAL                        => 'the upload was interrupted',
            UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'the server could not store it',
            UPLOAD_ERR_EXTENSION                      => 'it was blocked by the server',
            default                                   => 'unknown error',
        };
    }

    // -----------------------------------------------------------------------
    // Notifications
    // -----------------------------------------------------------------------

    /**
     * @param array<string,mixed>|null $department
     */
    private function notifyCreated(
        int $ticketId,
        int $userId,
        string $ticketNumber,
        string $subject,
        string $message,
        ?array $department
    ): void {
        try {
            $this->mailer->sendToCustomer('ticket_created', $userId, [
                'ticket_number'  => $ticketNumber,
                'ticket_subject' => $subject,
                'department'     => (string) ($department['name'] ?? 'Support'),
                'priority'       => 'normal',
                'message'        => substr($message, 0, 2000),
                'ticket_url'     => url('/client/tickets/' . $ticketId),
            ], 4);
        } catch (\Throwable $e) {
            Logger::error('Ticket notification failed', ['error' => $e->getMessage(), 'ticket_id' => $ticketId]);
        }
    }

    private function notifyReply(int $ticketId, bool $isStaff, string $message, int $authorId): void
    {
        $ticket = $this->tickets->findDetailed($ticketId);
        if ($ticket === null) {
            return;
        }

        if ($isStaff) {
            // Notify the customer.
            try {
                $this->mailer->sendToCustomer('ticket_reply', (int) $ticket['user_id'], [
                    'ticket_number'  => (string) $ticket['ticket_number'],
                    'ticket_subject' => (string) $ticket['subject'],
                    'author'         => 'Our support team',
                    'message'        => substr($message, 0, 2000),
                    'ticket_url'     => url('/client/tickets/' . $ticketId),
                ], 3);
            } catch (\Throwable $e) {
                Logger::error('Ticket reply email failed', ['error' => $e->getMessage(), 'ticket_id' => $ticketId]);
            }

            NotificationService::push(
                (int) $ticket['user_id'],
                NotificationService::TICKET_REPLY,
                'Reply on ticket ' . (string) $ticket['ticket_number'],
                substr(strip_tags($message), 0, 160),
                '/client/tickets/' . $ticketId
            );

            return;
        }

        // Customer replied: tell the assignee, or the general admin address.
        try {
            $this->mailer->sendToAdmin('ticket_reply', [
                'customer_name'  => trim(((string) $ticket['first_name']) . ' ' . ((string) $ticket['last_name'])),
                'ticket_number'  => (string) $ticket['ticket_number'],
                'ticket_subject' => (string) $ticket['subject'],
                'author'         => trim(((string) $ticket['first_name']) . ' ' . ((string) $ticket['last_name'])),
                'message'        => substr($message, 0, 2000),
                'ticket_url'     => url('/admin/tickets/' . $ticketId),
            ], 4);
        } catch (\Throwable $e) {
            Logger::error('Ticket admin notification failed', ['error' => $e->getMessage(), 'ticket_id' => $ticketId]);
        }
    }

    /**
     * @return array{success:bool,message:string,ticket_id:int,warnings:list<string>}
     */
    private function fail(string $message): array
    {
        return ['success' => false, 'message' => $message, 'ticket_id' => 0, 'warnings' => []];
    }
}
