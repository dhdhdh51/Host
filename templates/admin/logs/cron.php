<?php /** @var App\Core\Paginator $paginator @var string $job @var list<string> $jobs @var list<array<string,mixed>> $latest */ ?>
<?php if ($latest === []): ?>
    <div class="alert alert--warning">
        <strong>No cron run has ever been recorded.</strong>
        Renewals, provisioning, suspension and email delivery all depend on cron. See CRON_SETUP.md.
    </div>
<?php else: ?>
    <div class="stats">
        <?php foreach ($latest as $run): ?>
            <div class="stat <?= (string) $run['status'] === 'failed' ? 'stat--danger' : ((string) $run['status'] === 'success' ? 'stat--success' : '') ?>">
                <div class="stat__label"><?= e((string) $run['job']) ?></div>
                <div class="stat__value" style="font-size:1rem"><?= e(human_status((string) $run['status'])) ?></div>
                <div class="stat__hint"><?= e(format_date((string) $run['started_at'], true)) ?>
                    &middot; <?= e((string) (int) $run['processed']) ?> processed</div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="card">
    <form method="get" action="<?= e(url('/admin/logs/cron')) ?>" class="filters">
        <div class="field"><label for="job">Job</label>
            <select id="job" name="job" onchange="this.form.submit()">
                <option value="">All jobs</option>
                <?php foreach ($jobs as $j): ?><option value="<?= e($j) ?>" <?= $job === $j ? 'selected' : '' ?>><?= e($j) ?></option><?php endforeach; ?>
            </select></div>
        <div class="btn-row"><button class="btn btn--ghost btn--sm" type="submit">Filter</button></div>
    </form>
    <div class="card__body card__body--flush">
        <?php if ($paginator->isEmpty()): ?>
            <div class="empty"><div class="empty__icon">&#8986;</div><h3>No cron history</h3>
                <p>Each run records what it processed, what failed and how long it took.</p></div>
        <?php else: ?>
            <div class="table-wrap"><table class="data stack">
                <thead><tr><th>Job</th><th>Started</th><th>Status</th><th class="right">Processed</th><th class="right">Failed</th><th>Duration</th><th>Summary</th></tr></thead>
                <tbody>
                <?php foreach ($paginator->items as $run): ?>
                    <tr>
                        <td data-label="Job"><strong><?= e((string) $run['job']) ?></strong>
                            <div class="tiny muted"><?= e((string) $run['triggered_by']) ?></div></td>
                        <td data-label="Started" class="small nowrap"><?= e(format_date((string) $run['started_at'], true)) ?></td>
                        <td data-label="Status">
                            <span class="badge badge--<?= e(status_badge((string) $run['status'])) ?>"><?= e(human_status((string) $run['status'])) ?></span>
                        </td>
                        <td data-label="Processed" class="right"><?= e((string) (int) $run['processed']) ?></td>
                        <td data-label="Failed" class="right"><?= e((string) (int) $run['failed']) ?></td>
                        <td data-label="Duration" class="small"><?= e((string) (int) ($run['duration_ms'] ?? 0)) ?> ms</td>
                        <td data-label="Summary" class="small" style="max-width:420px">
                            <?= nl2br(e(substr((string) ($run['summary'] ?? ''), 0, 400))) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody></table></div>
            <?= view('partials/pagination', ['paginator' => $paginator]) ?>
        <?php endif; ?>
    </div>
</div>
