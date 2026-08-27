<?php
/**
 * @var array<string,mixed>       $ticket
 * @var list<array<string,mixed>> $messages
 * @var list<array<string,mixed>> $staff
 * @var list<array<string,mixed>> $departments
 * @var bool                      $canReply
 */
$id = (int) $ticket['id'];
?>
<p class="small"><a href="<?= e(url('/admin/tickets')) ?>">&larr; All tickets</a></p>

<div style="display:grid;gap:1.25rem;grid-template-columns:minmax(0,1.6fr) minmax(0,1fr);align-items:start" class="cart-grid">
    <div>
        <div class="card">
            <div class="card__head">
                <div>
                    <h2 style="margin-bottom:.1rem"><?= e((string) $ticket['subject']) ?></h2>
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
                <span class="badge badge--<?= e(status_badge((string) $ticket['status'])) ?>"><?= e(human_status((string) $ticket['status'])) ?></span>
            </div>
            <div class="card__body">
                <div class="thread">
                    <?php foreach ($messages as $message): ?>
                        <?php
                        $type  = (string) $message['author_type'];
                        $class = (int) $message['is_internal'] === 1 ? 'internal' : $type;
                        ?>
                        <div class="msg msg--<?= e($class) ?>">
                            <div class="msg__head">
                                <strong>
                                    <?php if ((int) $message['is_internal'] === 1): ?>
                                        Internal note &mdash; <?= e((string) ($message['user_full_name'] ?? 'Staff')) ?>
                                    <?php elseif ($type === 'staff'): ?>
                                        <?= e((string) ($message['user_full_name'] ?? 'Support')) ?> (staff)
                                    <?php elseif ($type === 'system'): ?>
                                        System
                                    <?php else: ?>
                                        <?= e((string) ($message['user_full_name'] ?? 'Customer')) ?>
                                    <?php endif; ?>
                                </strong>
                                <span class="muted"><?= e(format_date((string) $message['created_at'], true)) ?> UTC</span>
                                <?php if (($message['ip_address'] ?? '') !== ''): ?>
                                    <span class="tiny muted"><?= e((string) $message['ip_address']) ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="msg__body"><?= e((string) $message['message']) ?></div>
                            <?php if (($message['attachments'] ?? []) !== []): ?>
                                <div class="msg__files">
                                    <?php foreach ($message['attachments'] as $file): ?>
                                        <a href="<?= e(url('/admin/tickets/attachment/' . (int) $file['id'])) ?>">
                                            &#128206; <?= e((string) $file['filename']) ?>
                                            (<?= e(number_format((int) $file['size_bytes'] / 1024, 0)) ?> KB)</a>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <?php if ($canReply): ?>
            <div class="card">
                <div class="card__head"><h3>Reply</h3></div>
                <div class="card__body">
                    <form method="post" action="<?= e(url('/admin/tickets/' . $id . '/reply')) ?>" enctype="multipart/form-data">
                        <?= csrf_field() ?>
                        <div class="field">
                            <label for="message">Message <span class="req">*</span></label>
                            <textarea id="message" name="message" rows="7" maxlength="20000" required></textarea>
                        </div>
                        <div class="field">
                            <label for="attachments">Attachments</label>
                            <input id="attachments" name="attachments[]" type="file" multiple>
                        </div>
                        <div class="check mb-1">
                            <input id="internal" name="internal" type="checkbox" value="1">
                            <label for="internal">
                                Internal note &mdash; visible to staff only, does not email the customer or change the status
                            </label>
                        </div>
                        <div class="check mb-2">
                            <input id="close_after" name="close_after" type="checkbox" value="1">
                            <label for="close_after">Close the ticket after sending</label>
                        </div>
                        <button class="btn" type="submit">Send reply</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <div>
        <div class="card">
            <div class="card__head"><h3>Customer</h3></div>
            <div class="card__body">
                <table class="kv">
                    <tbody>
                    <tr><th>Name</th><td>
                        <a href="<?= e(url('/admin/customers/' . (int) $ticket['user_id'])) ?>">
                            <?= e(trim(((string) $ticket['first_name']) . ' ' . ((string) $ticket['last_name']))) ?></a></td></tr>
                    <tr><th>Email</th><td class="small"><?= e((string) $ticket['customer_email']) ?></td></tr>
                    <?php if (($ticket['service_domain'] ?? '') !== ''): ?>
                        <tr><th>Service</th><td>
                            <a href="<?= e(url('/admin/services/' . (int) $ticket['service_id'])) ?>"><?= e((string) $ticket['service_domain']) ?></a></td></tr>
                    <?php endif; ?>
                    <tr><th>Opened</th><td><?= e(format_date((string) $ticket['created_at'], true)) ?></td></tr>
                    <tr><th>Last reply</th><td><?= e(format_date((string) ($ticket['last_reply_at'] ?? ''), true)) ?>
                        <?php if (($ticket['last_reply_by'] ?? '') !== ''): ?>
                            <div class="tiny muted">by <?= e((string) $ticket['last_reply_by']) ?></div>
                        <?php endif; ?></td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if ($canReply): ?>
            <div class="card">
                <div class="card__head"><h3>Manage</h3></div>
                <div class="card__body">
                    <form method="post" action="<?= e(url('/admin/tickets/' . $id . '/assign')) ?>" class="mb-2">
                        <?= csrf_field() ?>
                        <div class="field">
                            <label for="assigned_to">Assign to</label>
                            <select id="assigned_to" name="assigned_to">
                                <option value="0">Unassigned</option>
                                <?php foreach ($staff as $s): ?>
                                    <option value="<?= e((string) (int) $s['id']) ?>"
                                        <?= (int) ($ticket['assigned_to'] ?? 0) === (int) $s['id'] ? 'selected' : '' ?>>
                                        <?= e(trim(((string) $s['first_name']) . ' ' . ((string) $s['last_name']))) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button class="btn btn--ghost btn--block btn--sm" type="submit">Save assignee</button>
                    </form>

                    <form method="post" action="<?= e(url('/admin/tickets/' . $id . '/priority')) ?>" class="mb-2">
                        <?= csrf_field() ?>
                        <div class="field">
                            <label for="priority">Priority</label>
                            <select id="priority" name="priority">
                                <?php foreach (['low', 'medium', 'high', 'urgent'] as $p): ?>
                                    <option value="<?= e($p) ?>" <?= (string) $ticket['priority'] === $p ? 'selected' : '' ?>><?= e(ucfirst($p)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button class="btn btn--ghost btn--block btn--sm" type="submit">Save priority</button>
                    </form>

                    <?php if ((string) $ticket['status'] !== 'closed'): ?>
                        <form method="post" action="<?= e(url('/admin/tickets/' . $id . '/close')) ?>"
                              data-confirm="Close this ticket?">
                            <?= csrf_field() ?>
                            <button class="btn btn--ghost btn--block btn--sm" type="submit">Close ticket</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<style>@media (max-width: 980px) { .cart-grid { grid-template-columns: 1fr !important; } }</style>
