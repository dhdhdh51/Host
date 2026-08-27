<?php /** @var array<string,mixed> $log @var string $payload */ ?>
<p class="small"><a href="<?= e(url('/admin/logs/webhooks')) ?>">&larr; Webhook logs</a></p>
<div class="card">
    <div class="card__head">
        <h2><?= e(ucfirst((string) $log['gateway'])) ?> webhook #<?= e((string) (int) $log['id']) ?></h2>
        <span class="badge badge--<?= (int) $log['signature_valid'] === 1 ? 'success' : 'danger' ?>">
            Signature <?= (int) $log['signature_valid'] === 1 ? 'valid' : 'rejected' ?></span>
    </div>
    <div class="card__body">
        <?php if ((int) $log['signature_valid'] === 0): ?>
            <div class="alert alert--error">
                This delivery failed signature verification and was <strong>not</strong> processed. If it came from your
                gateway, check that the webhook secret in Settings matches the dashboard exactly.
            </div>
        <?php endif; ?>
        <table class="kv">
            <tbody>
            <tr><th>When</th><td><?= e(format_date((string) $log['created_at'], true)) ?> UTC</td></tr>
            <tr><th>Event</th><td><?= e((string) ($log['event'] ?? '—')) ?></td></tr>
            <tr><th>Reference</th><td class="small break"><code><?= e((string) ($log['reference'] ?? '—')) ?></code></td></tr>
            <tr><th>Responded</th><td>HTTP <?= e((string) (int) $log['http_status']) ?></td></tr>
            <tr><th>Processed</th><td><?= (int) $log['processed'] === 1 ? 'Yes' : 'No' ?></td></tr>
            <tr><th>Duplicate</th><td><?= (int) $log['duplicate'] === 1 ? 'Yes - ignored safely' : 'No' ?></td></tr>
            <tr><th>Source IP</th><td class="small"><?= e((string) ($log['ip_address'] ?? '')) ?></td></tr>
            <?php if (($log['error'] ?? '') !== ''): ?>
                <tr><th>Message</th><td class="small"><?= e((string) $log['error']) ?></td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php if ($payload !== ''): ?>
    <div class="card"><div class="card__head"><h3>Payload (sanitised)</h3></div>
        <div class="card__body"><pre><?= e($payload) ?></pre></div></div>
<?php endif; ?>
