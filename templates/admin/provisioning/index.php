<?php
/**
 * @var App\Core\Paginator $paginator
 * @var string             $status
 * @var array<string,int>  $stats
 * @var bool               $enabled
 */
$statuses = ['' => 'All', 'queued' => 'Queued', 'processing' => 'Processing', 'retrying' => 'Retrying',
             'failed' => 'Failed', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];
?>
<?php if (!$enabled): ?>
    <div class="alert alert--warning">
        <strong>Automatic provisioning is switched off.</strong>
        Paid orders will wait for manual setup.
        <a href="<?= e(url('/admin/settings/provisioning')) ?>">Turn it back on</a>.
    </div>
<?php endif; ?>

<div class="stats">
    <a class="stat" href="<?= e(url('/admin/provisioning?status=queued')) ?>">
        <div class="stat__label">Queued</div><div class="stat__value"><?= e((string) $stats['queued']) ?></div></a>
    <a class="stat stat--warning" href="<?= e(url('/admin/provisioning?status=retrying')) ?>">
        <div class="stat__label">Retrying</div><div class="stat__value"><?= e((string) $stats['retrying']) ?></div></a>
    <a class="stat" href="<?= e(url('/admin/provisioning?status=processing')) ?>">
        <div class="stat__label">Processing</div><div class="stat__value"><?= e((string) $stats['processing']) ?></div></a>
    <a class="stat stat--danger" href="<?= e(url('/admin/provisioning?status=failed')) ?>">
        <div class="stat__label">Failed</div><div class="stat__value"><?= e((string) $stats['failed']) ?></div></a>
    <a class="stat stat--success" href="<?= e(url('/admin/provisioning?status=completed')) ?>">
        <div class="stat__label">Completed</div><div class="stat__value"><?= e(number_format($stats['completed'])) ?></div></a>
</div>

<div class="card">
    <form method="get" action="<?= e(url('/admin/provisioning')) ?>" class="filters">
        <div class="field">
            <label for="status">Status</label>
            <select id="status" name="status" onchange="this.form.submit()">
                <?php foreach ($statuses as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="btn-row">
            <button class="btn btn--ghost btn--sm" type="submit">Filter</button>
            <button class="btn btn--sm" type="submit" form="run-queue">Run queue now</button>
        </div>
    </form>

    <div class="card__body card__body--flush">
        <?php if ($paginator->isEmpty()): ?>
            <div class="empty">
                <div class="empty__icon">&#9881;</div>
                <h3>The queue is empty</h3>
                <p>Jobs appear here when a payment is verified or when staff trigger a service action.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data stack">
                    <thead>
                    <tr><th>Job</th><th>Action</th><th>Target</th><th>Server</th><th>Status</th>
                        <th>Attempts</th><th>Runs at</th><th class="actions"></th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($paginator->items as $job): ?>
                        <tr>
                            <td data-label="Job">
                                <a href="<?= e(url('/admin/provisioning/' . (int) $job['id'])) ?>">#<?= e((string) (int) $job['id']) ?></a>
                                <?php if (($job['order_number'] ?? '') !== ''): ?>
                                    <div class="tiny muted"><?= e((string) $job['order_number']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td data-label="Action"><span class="badge badge--muted"><?= e(human_status((string) $job['action'])) ?></span></td>
                            <td data-label="Target">
                                <?php if (($job['domain'] ?? '') !== ''): ?>
                                    <a href="<?= e(url('/admin/services/' . (int) $job['service_id'])) ?>"><?= e((string) $job['domain']) ?></a>
                                <?php else: ?>
                                    <span class="muted">&mdash;</span>
                                <?php endif; ?>
                            </td>
                            <td data-label="Server" class="small"><?= e((string) ($job['server_name'] ?? '—')) ?></td>
                            <td data-label="Status">
                                <span class="badge badge--<?= e(status_badge((string) $job['status'])) ?>">
                                    <?= e(human_status((string) $job['status'])) ?>
                                </span>
                                <?php if (($job['last_error'] ?? '') !== ''): ?>
                                    <div class="tiny" style="color:var(--danger)"><?= e(substr((string) $job['last_error'], 0, 90)) ?></div>
                                <?php endif; ?>
                            </td>
                            <td data-label="Attempts"><?= e((string) (int) $job['attempts']) ?>/<?= e((string) (int) $job['max_attempts']) ?></td>
                            <td data-label="Runs at" class="small nowrap"><?= e(format_date((string) $job['run_at'], true)) ?></td>
                            <td class="actions" data-label="">
                                <a class="btn btn--sm btn--ghost" href="<?= e(url('/admin/provisioning/' . (int) $job['id'])) ?>">Open</a>
                                <?php if (in_array((string) $job['status'], ['failed', 'retrying', 'cancelled'], true)): ?>
                                    <form method="post" action="<?= e(url('/admin/provisioning/' . (int) $job['id'] . '/retry')) ?>" style="display:inline">
                                        <?= csrf_field() ?>
                                        <button class="btn btn--sm btn--link" type="submit">Retry</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?= view('partials/pagination', ['paginator' => $paginator]) ?>
        <?php endif; ?>
    </div>
</div>

<form method="post" id="run-queue" action="<?= e(url('/admin/provisioning/run')) ?>">
    <?= csrf_field() ?>
</form>
