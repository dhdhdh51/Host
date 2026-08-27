<?php
/**
 * @var array<string,mixed> $job
 * @var string              $payload
 * @var string              $response
 */
$jobId = (int) $job['id'];
?>
<p class="small"><a href="<?= e(url('/admin/provisioning')) ?>">&larr; Provisioning queue</a></p>

<div style="display:grid;gap:1.25rem;grid-template-columns:minmax(0,1.4fr) minmax(0,1fr);align-items:start" class="cart-grid">
    <div>
        <div class="card">
            <div class="card__head">
                <h2>Job #<?= e((string) $jobId) ?> &mdash; <?= e(human_status((string) $job['action'])) ?></h2>
                <span class="badge badge--<?= e(status_badge((string) $job['status'])) ?>">
                    <?= e(human_status((string) $job['status'])) ?>
                </span>
            </div>
            <div class="card__body">
                <?php if (($job['last_error'] ?? '') !== ''): ?>
                    <div class="alert alert--error">
                        <strong>Last error</strong>
                        <div class="small"><?= e((string) $job['last_error']) ?></div>
                    </div>
                <?php endif; ?>

                <table class="kv">
                    <tbody>
                    <tr><th>Service</th>
                        <td>
                            <?php if (($job['domain'] ?? '') !== ''): ?>
                                <a href="<?= e(url('/admin/services/' . (int) $job['service_id'])) ?>"><?= e((string) $job['domain']) ?></a>
                                <div class="tiny muted"><?= e(human_status((string) ($job['service_status'] ?? ''))) ?></div>
                            <?php else: ?>
                                <span class="muted">Not linked</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr><th>Customer</th><td><?= e((string) ($job['customer'] ?? '—')) ?></td></tr>
                    <tr><th>Order</th>
                        <td>
                            <?php if (($job['order_number'] ?? '') !== ''): ?>
                                <a href="<?= e(url('/admin/orders/' . (int) $job['order_id'])) ?>"><?= e((string) $job['order_number']) ?></a>
                            <?php else: ?>
                                <span class="muted">&mdash;</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr><th>Server</th><td><?= e((string) ($job['server_name'] ?? '—')) ?></td></tr>
                    <tr><th>Attempts</th><td><?= e((string) (int) $job['attempts']) ?> of <?= e((string) (int) $job['max_attempts']) ?></td></tr>
                    <tr><th>Priority</th><td><?= e((string) (int) $job['priority']) ?></td></tr>
                    <tr><th>Runs at</th><td><?= e(format_date((string) $job['run_at'], true)) ?> UTC</td></tr>
                    <tr><th>Locked by</th><td class="small"><?= e((string) ($job['locked_by'] ?? '—')) ?></td></tr>
                    <tr><th>Completed</th><td><?= e(format_date((string) ($job['completed_at'] ?? ''), true)) ?></td></tr>
                    <tr><th>Idempotency key</th><td class="small break"><code><?= e((string) $job['idempotency_key']) ?></code></td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if ($payload !== ''): ?>
            <div class="card">
                <div class="card__head"><h3>Payload</h3></div>
                <div class="card__body"><pre><?= e($payload) ?></pre></div>
            </div>
        <?php endif; ?>

        <?php if ($response !== ''): ?>
            <div class="card">
                <div class="card__head"><h3>Last response (sanitised)</h3></div>
                <div class="card__body"><pre><?= e($response) ?></pre></div>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card__head"><h3>Actions</h3></div>
        <div class="card__body">
            <?php if (in_array((string) $job['status'], ['failed', 'retrying', 'cancelled'], true)): ?>
                <form method="post" action="<?= e(url('/admin/provisioning/' . $jobId . '/retry')) ?>" class="mb-2">
                    <?= csrf_field() ?>
                    <button class="btn btn--block btn--sm" type="submit">Requeue this job</button>
                    <div class="hint">Attempts reset to zero and the job runs on the next worker cycle.</div>
                </form>
            <?php endif; ?>

            <?php if (in_array((string) $job['status'], ['queued', 'retrying', 'failed'], true)): ?>
                <form method="post" action="<?= e(url('/admin/provisioning/' . $jobId . '/cancel')) ?>"
                      data-confirm="Cancel this job? The service will stay in its current state.">
                    <?= csrf_field() ?>
                    <button class="btn btn--ghost btn--block btn--sm" type="submit">Cancel job</button>
                </form>
            <?php endif; ?>

            <?php if ((string) $job['status'] === 'completed'): ?>
                <p class="small muted mb-0">This job completed successfully. Nothing to do.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<style>@media (max-width: 980px) { .cart-grid { grid-template-columns: 1fr !important; } }</style>
