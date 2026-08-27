<?php /** @var App\Core\Paginator $paginator @var string $search @var string $result */ ?>
<div class="card">
    <form method="get" action="<?= e(url('/admin/logs/api')) ?>" class="filters">
        <div class="field field--wide"><label for="q">Search</label>
            <input id="q" name="q" type="search" value="<?= e($search) ?>" placeholder="Endpoint or error text"></div>
        <div class="field"><label for="result">Result</label>
            <select id="result" name="result">
                <option value="">All</option>
                <option value="success" <?= $result === 'success' ? 'selected' : '' ?>>Success</option>
                <option value="failed" <?= $result === 'failed' ? 'selected' : '' ?>>Failed</option>
            </select></div>
        <div class="btn-row"><button class="btn btn--sm" type="submit">Filter</button>
            <a class="btn btn--ghost btn--sm" href="<?= e(url('/admin/logs/api')) ?>">Reset</a></div>
    </form>
    <div class="card__body card__body--flush">
        <?php if ($paginator->isEmpty()): ?>
            <div class="empty"><div class="empty__icon">&#8644;</div><h3>No API calls logged</h3>
                <p>Every CyberPanel request is recorded here with credentials stripped out.</p></div>
        <?php else: ?>
            <div class="table-wrap"><table class="data stack">
                <thead><tr><th>When</th><th>Server</th><th>Action</th><th>HTTP</th><th>Result</th><th>Time</th><th class="actions"></th></tr></thead>
                <tbody>
                <?php foreach ($paginator->items as $log): ?>
                    <tr>
                        <td data-label="When" class="small nowrap"><?= e(format_date((string) $log['created_at'], true)) ?></td>
                        <td data-label="Server" class="small"><?= e((string) ($log['server_name'] ?? '—')) ?></td>
                        <td data-label="Action" class="small"><code><?= e((string) $log['endpoint']) ?></code></td>
                        <td data-label="HTTP"><?= e((string) ($log['http_status'] ?? '—')) ?></td>
                        <td data-label="Result">
                            <span class="badge badge--<?= (int) $log['success'] === 1 ? 'success' : 'danger' ?>">
                                <?= (int) $log['success'] === 1 ? 'OK' : 'Failed' ?></span>
                            <?php if (($log['error'] ?? '') !== ''): ?>
                                <div class="tiny" style="color:var(--danger)"><?= e(substr((string) $log['error'], 0, 80)) ?></div>
                            <?php endif; ?>
                        </td>
                        <td data-label="Time" class="small"><?= e((string) (int) ($log['execution_ms'] ?? 0)) ?> ms</td>
                        <td class="actions" data-label=""><a class="btn btn--sm btn--ghost" href="<?= e(url('/admin/logs/api/' . (int) $log['id'])) ?>">View</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody></table></div>
            <?= view('partials/pagination', ['paginator' => $paginator]) ?>
        <?php endif; ?>
    </div>
</div>
