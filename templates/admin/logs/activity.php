<?php /** @var App\Core\Paginator $paginator @var string $search @var string $module @var list<string> $modules */ ?>
<div class="card">
    <form method="get" action="<?= e(url('/admin/logs')) ?>" class="filters">
        <div class="field field--wide"><label for="q">Search</label>
            <input id="q" name="q" type="search" value="<?= e($search) ?>" placeholder="Description, user, action or IP"></div>
        <div class="field"><label for="module">Module</label>
            <select id="module" name="module"><option value="">All modules</option>
                <?php foreach ($modules as $m): ?><option value="<?= e($m) ?>" <?= $module === $m ? 'selected' : '' ?>><?= e($m) ?></option><?php endforeach; ?>
            </select></div>
        <div class="btn-row"><button class="btn btn--sm" type="submit">Search</button>
            <a class="btn btn--ghost btn--sm" href="<?= e(url('/admin/logs')) ?>">Reset</a></div>
    </form>
    <div class="card__body card__body--flush">
        <?php if ($paginator->isEmpty()): ?>
            <div class="empty"><div class="empty__icon">&#128220;</div><h3>No audit entries</h3>
                <p>Staff and automation actions are recorded here and cannot be edited or deleted from the UI.</p></div>
        <?php else: ?>
            <div class="table-wrap"><table class="data stack">
                <thead><tr><th>When</th><th>Actor</th><th>Module</th><th>Action</th><th>Description</th><th>IP</th></tr></thead>
                <tbody>
                <?php foreach ($paginator->items as $log): ?>
                    <tr>
                        <td data-label="When" class="small nowrap"><?= e(format_date((string) $log['created_at'], true)) ?></td>
                        <td data-label="Actor" class="small"><?= e((string) ($log['user_name'] ?? 'System')) ?>
                            <div class="tiny muted"><?= e((string) ($log['role'] ?? '')) ?></div></td>
                        <td data-label="Module"><span class="badge badge--muted"><?= e((string) $log['module']) ?></span></td>
                        <td data-label="Action" class="small"><code><?= e((string) $log['action']) ?></code></td>
                        <td data-label="Description" class="small"><?= e((string) $log['description']) ?></td>
                        <td data-label="IP" class="tiny muted"><?= e((string) ($log['ip_address'] ?? '')) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody></table></div>
            <?= view('partials/pagination', ['paginator' => $paginator]) ?>
        <?php endif; ?>
    </div>
</div>
