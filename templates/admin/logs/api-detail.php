<?php /** @var array<string,mixed> $log @var string $request @var string $response */ ?>
<p class="small"><a href="<?= e(url('/admin/logs/api')) ?>">&larr; API logs</a></p>
<div class="card">
    <div class="card__head">
        <h2>API call #<?= e((string) (int) $log['id']) ?></h2>
        <span class="badge badge--<?= (int) $log['success'] === 1 ? 'success' : 'danger' ?>">
            <?= (int) $log['success'] === 1 ? 'Success' : 'Failed' ?></span>
    </div>
    <div class="card__body">
        <table class="kv">
            <tbody>
            <tr><th>When</th><td><?= e(format_date((string) $log['created_at'], true)) ?> UTC</td></tr>
            <tr><th>Service</th><td><?= e((string) $log['service']) ?></td></tr>
            <tr><th>Action</th><td><code><?= e((string) $log['endpoint']) ?></code></td></tr>
            <tr><th>Method</th><td><?= e((string) $log['method']) ?></td></tr>
            <tr><th>HTTP status</th><td><?= e((string) ($log['http_status'] ?? '—')) ?></td></tr>
            <tr><th>Duration</th><td><?= e((string) (int) ($log['execution_ms'] ?? 0)) ?> ms</td></tr>
            <?php if (($log['related_type'] ?? '') !== ''): ?>
                <tr><th>Related</th><td><?= e((string) $log['related_type']) ?> #<?= e((string) (int) ($log['related_id'] ?? 0)) ?></td></tr>
            <?php endif; ?>
            <?php if (($log['error'] ?? '') !== ''): ?>
                <tr><th>Error</th><td class="small" style="color:var(--danger)"><?= e((string) $log['error']) ?></td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php if ($request !== ''): ?>
    <div class="card"><div class="card__head"><h3>Request (credentials removed)</h3></div>
        <div class="card__body"><pre><?= e($request) ?></pre></div></div>
<?php endif; ?>
<?php if ($response !== ''): ?>
    <div class="card"><div class="card__head"><h3>Response (sanitised, truncated)</h3></div>
        <div class="card__body"><pre><?= e($response) ?></pre></div></div>
<?php endif; ?>
