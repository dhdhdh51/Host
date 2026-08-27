<?php
/**
 * @var array<string,list<array<string,mixed>>> $grouped
 * @var array{queued:int,failed:int,sent_today:int} $queueStats
 */
?>
<div class="stats">
    <a class="stat" href="<?= e(url('/admin/emails/queue?status=queued')) ?>">
        <div class="stat__label">Queued</div><div class="stat__value"><?= e((string) $queueStats['queued']) ?></div></a>
    <a class="stat <?= $queueStats['failed'] > 0 ? 'stat--danger' : '' ?>" href="<?= e(url('/admin/emails/queue?status=failed')) ?>">
        <div class="stat__label">Failed</div><div class="stat__value"><?= e((string) $queueStats['failed']) ?></div></a>
    <div class="stat stat--success"><div class="stat__label">Sent today</div>
        <div class="stat__value"><?= e((string) $queueStats['sent_today']) ?></div></div>
</div>

<?php foreach ($grouped as $type => $templates): ?>
    <div class="card">
        <div class="card__head">
            <h2><?= e(ucfirst((string) $type)) ?> emails</h2>
            <div class="grow"></div>
            <a class="btn btn--ghost btn--sm" href="<?= e(url('/admin/emails/queue')) ?>">Mail queue</a>
        </div>
        <div class="card__body card__body--flush">
            <div class="table-wrap"><table class="data stack">
                <thead><tr><th>Template</th><th>Subject</th><th>Key</th><th>Status</th><th class="actions"></th></tr></thead>
                <tbody>
                <?php foreach ($templates as $template): ?>
                    <tr>
                        <td data-label="Template"><strong><?= e((string) $template['name']) ?></strong></td>
                        <td data-label="Subject" class="small"><?= e((string) $template['subject']) ?></td>
                        <td data-label="Key" class="small"><code><?= e((string) $template['template_key']) ?></code></td>
                        <td data-label="Status">
                            <?= (int) $template['enabled'] === 1
                                ? '<span class="badge badge--success">Enabled</span>'
                                : '<span class="badge badge--muted">Disabled</span>' ?></td>
                        <td class="actions" data-label="">
                            <a class="btn btn--sm btn--ghost" href="<?= e(url('/admin/emails/' . (int) $template['id'])) ?>">Edit</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody></table></div>
        </div>
    </div>
<?php endforeach; ?>

<div class="card">
    <div class="card__body small muted">
        Templates hold the inner HTML only; the shared branding wrapper lives in
        <code>templates/emails/layout.php</code> so a change to your logo or footer applies everywhere at once.
        Disabling a template silently skips that notification.
    </div>
</div>
