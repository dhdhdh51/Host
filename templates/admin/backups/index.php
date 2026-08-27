<?php
/**
 * @var list<array<string,mixed>>   $backups
 * @var App\Services\BackupService  $service
 * @var bool                        $writable
 */
?>
<?php if (!$writable): ?>
    <div class="alert alert--error">
        <strong>storage/backups is not writable.</strong> Set it to 755 (or 775) before creating a backup.
    </div>
<?php endif; ?>

<div class="card">
    <div class="card__head">
        <h2>Database backups</h2>
        <div class="grow"></div>
        <form method="post" action="<?= e(url('/admin/backups')) ?>"
              data-confirm="Create a full database backup now? This can take a while on a large database.">
            <?= csrf_field() ?>
            <button class="btn btn--sm" type="submit" <?= $writable ? '' : 'disabled' ?>>Create backup</button>
        </form>
    </div>
    <div class="card__body card__body--flush">
        <?php if ($backups === []): ?>
            <div class="empty">
                <div class="empty__icon">&#128190;</div>
                <h3>No backups yet</h3>
                <p>
                    A backup is a full SQL dump written to <code>storage/backups</code>, which is denied to the web.
                    Take one before any risky change, and store a copy off the server together with your
                    <code>config/config.php</code> encryption key.
                </p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data stack">
                    <thead><tr><th>File</th><th>Created</th><th>By</th><th class="right">Size</th><th class="right">Tables</th><th>Status</th><th class="actions"></th></tr></thead>
                    <tbody>
                    <?php foreach ($backups as $backup): ?>
                        <tr>
                            <td data-label="File" class="small break"><code><?= e((string) $backup['filename']) ?></code></td>
                            <td data-label="Created" class="small nowrap"><?= e(format_date((string) $backup['created_at'], true)) ?></td>
                            <td data-label="By" class="small"><?= e((string) ($backup['created_by_name'] ?? 'System')) ?></td>
                            <td data-label="Size" class="right"><?= e($service->humanSize((int) $backup['size_bytes'])) ?></td>
                            <td data-label="Tables" class="right"><?= e((string) (int) $backup['tables']) ?></td>
                            <td data-label="Status">
                                <span class="badge badge--<?= e(status_badge((string) $backup['status'])) ?>"><?= e(human_status((string) $backup['status'])) ?></span>
                                <?php if (($backup['error'] ?? '') !== ''): ?>
                                    <div class="tiny" style="color:var(--danger)"><?= e(substr((string) $backup['error'], 0, 90)) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="actions" data-label="">
                                <?php if ((string) $backup['status'] === 'completed'): ?>
                                    <a class="btn btn--sm btn--ghost" href="<?= e(url('/admin/backups/' . (int) $backup['id'] . '/download')) ?>">Download</a>
                                <?php endif; ?>
                                <form method="post" action="<?= e(url('/admin/backups/' . (int) $backup['id'] . '/delete')) ?>"
                                      style="display:inline" data-confirm="Delete this backup file permanently?">
                                    <?= csrf_field() ?>
                                    <button class="btn btn--sm btn--link" type="submit" style="color:var(--danger)">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    <div class="card__foot small muted">
        Backups older than 30 days are pruned by <code>cron/cleanup.php</code>. Restore with
        <code>mysql -u USER -p DATABASE &lt; backup.sql</code>. Backups contain customer data - never expose them publicly.
    </div>
</div>
