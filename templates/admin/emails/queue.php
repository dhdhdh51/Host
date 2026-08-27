<?php
/**
 * @var App\Core\Paginator $paginator
 * @var string $status
 * @var array{queued:int,failed:int,sent_today:int} $stats
 */
?>
<p class="small"><a href="<?= e(url('/admin/emails')) ?>">&larr; Email templates</a></p>

<div class="stats">
    <div class="stat"><div class="stat__label">Queued</div><div class="stat__value"><?= e((string) $stats['queued']) ?></div></div>
    <div class="stat <?= $stats['failed'] > 0 ? 'stat--danger' : '' ?>">
        <div class="stat__label">Failed</div><div class="stat__value"><?= e((string) $stats['failed']) ?></div></div>
    <div class="stat stat--success"><div class="stat__label">Sent today</div><div class="stat__value"><?= e((string) $stats['sent_today']) ?></div></div>
</div>

<div class="card">
    <form method="get" action="<?= e(url('/admin/emails/queue')) ?>" class="filters">
        <div class="field"><label for="status">Status</label>
            <select id="status" name="status" onchange="this.form.submit()">
                <?php foreach (['' => 'All', 'queued' => 'Queued', 'sending' => 'Sending', 'sent' => 'Sent', 'failed' => 'Failed'] as $v => $l): ?>
                    <option value="<?= e($v) ?>" <?= $status === $v ? 'selected' : '' ?>><?= e($l) ?></option>
                <?php endforeach; ?>
            </select></div>
        <div class="btn-row">
            <button class="btn btn--ghost btn--sm" type="submit">Filter</button>
            <?php if ($stats['failed'] > 0): ?>
                <button class="btn btn--sm" type="submit" form="retry-failed">Requeue failed</button>
            <?php endif; ?>
        </div>
    </form>
    <div class="card__body card__body--flush">
        <?php if ($paginator->isEmpty()): ?>
            <div class="empty"><div class="empty__icon">&#9993;</div><h3>The queue is empty</h3>
                <p>Outbound mail is queued so a slow SMTP server never delays checkout, then delivered by
                   <code>cron/email_queue.php</code>.</p></div>
        <?php else: ?>
            <div class="table-wrap"><table class="data stack">
                <thead><tr><th>Created</th><th>Recipient</th><th>Subject</th><th>Template</th><th>Status</th><th>Attempts</th><th>Error</th></tr></thead>
                <tbody>
                <?php foreach ($paginator->items as $mail): ?>
                    <tr>
                        <td data-label="Created" class="small nowrap"><?= e(format_date((string) $mail['created_at'], true)) ?></td>
                        <td data-label="Recipient" class="small break"><?= e((string) $mail['to_email']) ?></td>
                        <td data-label="Subject" class="small"><?= e((string) $mail['subject']) ?></td>
                        <td data-label="Template" class="tiny muted"><?= e((string) ($mail['template_key'] ?? '—')) ?></td>
                        <td data-label="Status">
                            <span class="badge badge--<?= e(status_badge((string) $mail['status'] === 'sent' ? 'completed' : (string) $mail['status'])) ?>">
                                <?= e(human_status((string) $mail['status'])) ?></span>
                            <?php if (($mail['sent_at'] ?? '') !== ''): ?>
                                <div class="tiny muted"><?= e(format_date((string) $mail['sent_at'], true)) ?></div>
                            <?php endif; ?>
                        </td>
                        <td data-label="Attempts"><?= e((string) (int) $mail['attempts']) ?></td>
                        <td data-label="Error" class="small" style="max-width:280px">
                            <?= e(substr((string) ($mail['last_error'] ?? ''), 0, 160)) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody></table></div>
            <?= view('partials/pagination', ['paginator' => $paginator]) ?>
        <?php endif; ?>
    </div>
</div>

<form method="post" id="retry-failed" action="<?= e(url('/admin/emails/queue/retry')) ?>">
    <?= csrf_field() ?>
</form>
