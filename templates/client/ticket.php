<?php
/**
 * @var array<string,mixed>       $ticket
 * @var list<array<string,mixed>> $messages
 * @var bool                      $attachments
 * @var int                       $maxFiles
 */
$ticketId = (int) $ticket['id'];
$isClosed = (string) $ticket['status'] === 'closed';
?>
<p class="small"><a href="<?= e(url('/client/tickets')) ?>">&larr; All tickets</a></p>

<div class="card">
    <div class="card__head">
        <div>
            <h2 style="margin-bottom:.15rem"><?= e((string) $ticket['subject']) ?></h2>
            <div class="small muted">
                <code><?= e((string) $ticket['ticket_number']) ?></code>
                &middot; <?= e((string) ($ticket['department_name'] ?? 'Support')) ?>
                &middot; <?= e(ucfirst((string) $ticket['priority'])) ?> priority
                <?php if (($ticket['service_domain'] ?? '') !== ''): ?>
                    &middot; <?= e((string) $ticket['service_domain']) ?>
                <?php endif; ?>
            </div>
        </div>
        <div class="grow"></div>
        <span class="badge badge--<?= e(status_badge((string) $ticket['status'])) ?>">
            <?= e(human_status((string) $ticket['status'])) ?>
        </span>
    </div>

    <div class="card__body">
        <div class="thread">
            <?php foreach ($messages as $message): ?>
                <?php $type = (string) $message['author_type']; ?>
                <div class="msg msg--<?= e($type) ?>">
                    <div class="msg__head">
                        <strong>
                            <?php if ($type === 'staff'): ?>
                                Support team
                            <?php elseif ($type === 'system'): ?>
                                System
                            <?php else: ?>
                                <?= e((string) ($message['user_full_name'] ?? 'You')) ?>
                            <?php endif; ?>
                        </strong>
                        <span class="muted"><?= e(format_date((string) $message['created_at'], true)) ?> UTC</span>
                    </div>
                    <div class="msg__body"><?= e((string) $message['message']) ?></div>
                    <?php if (($message['attachments'] ?? []) !== []): ?>
                        <div class="msg__files">
                            <?php foreach ($message['attachments'] as $file): ?>
                                <a href="<?= e(url('/client/tickets/attachment/' . (int) $file['id'])) ?>">
                                    &#128206; <?= e((string) $file['filename']) ?>
                                    (<?= e(number_format((int) $file['size_bytes'] / 1024, 0)) ?> KB)
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<?php if ($isClosed): ?>
    <div class="card">
        <div class="card__body center">
            <p class="mb-2">This ticket is closed. If the problem comes back, open a new ticket so it reaches the right team.</p>
            <a class="btn" href="<?= e(url('/client/tickets/new')) ?>">Open a new ticket</a>
        </div>
    </div>
<?php else: ?>
    <div class="card">
        <div class="card__head"><h3>Reply</h3></div>
        <div class="card__body">
            <form method="post" action="<?= e(url('/client/tickets/' . $ticketId . '/reply')) ?>" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <div class="field">
                    <label for="message">Your message <span class="req">*</span></label>
                    <textarea id="message" name="message" rows="6" maxlength="20000" required></textarea>
                </div>
                <?php if ($attachments): ?>
                    <div class="field">
                        <label for="attachments">Attachments</label>
                        <input id="attachments" name="attachments[]" type="file" multiple>
                        <div class="hint">Up to <?= e((string) $maxFiles) ?> file(s) per reply.</div>
                    </div>
                <?php endif; ?>
                <div class="btn-row">
                    <button class="btn" type="submit">Send reply</button>
                </div>
            </form>

            <form method="post" action="<?= e(url('/client/tickets/' . $ticketId . '/close')) ?>" class="mt-2"
                  data-confirm="Close this ticket? You can always open a new one.">
                <?= csrf_field() ?>
                <button class="btn btn--ghost btn--sm" type="submit">Mark as resolved and close</button>
            </form>
        </div>
    </div>
<?php endif; ?>
