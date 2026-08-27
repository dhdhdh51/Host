<?php /** @var App\Core\Paginator $paginator @var string $gateway @var list<string> $gateways */ ?>
<div class="card">
    <form method="get" action="<?= e(url('/admin/logs/webhooks')) ?>" class="filters">
        <div class="field"><label for="gateway">Gateway</label>
            <select id="gateway" name="gateway" onchange="this.form.submit()">
                <option value="">All gateways</option>
                <?php foreach ($gateways as $g): ?><option value="<?= e($g) ?>" <?= $gateway === $g ? 'selected' : '' ?>><?= e(ucfirst($g)) ?></option><?php endforeach; ?>
            </select></div>
        <div class="btn-row"><button class="btn btn--ghost btn--sm" type="submit">Filter</button></div>
    </form>
    <div class="card__body card__body--flush">
        <?php if ($paginator->isEmpty()): ?>
            <div class="empty"><div class="empty__icon">&#128225;</div><h3>No webhooks received</h3>
                <p>Configure the webhook URL in each gateway dashboard, then trigger a test event.</p></div>
        <?php else: ?>
            <div class="table-wrap"><table class="data stack">
                <thead><tr><th>When</th><th>Gateway</th><th>Event</th><th>Signature</th><th>Outcome</th><th>Reference</th><th class="actions"></th></tr></thead>
                <tbody>
                <?php foreach ($paginator->items as $log): ?>
                    <tr>
                        <td data-label="When" class="small nowrap"><?= e(format_date((string) $log['created_at'], true)) ?></td>
                        <td data-label="Gateway"><?= e(ucfirst((string) $log['gateway'])) ?></td>
                        <td data-label="Event" class="small"><?= e((string) ($log['event'] ?? '—')) ?></td>
                        <td data-label="Signature">
                            <span class="badge badge--<?= (int) $log['signature_valid'] === 1 ? 'success' : 'danger' ?>">
                                <?= (int) $log['signature_valid'] === 1 ? 'Valid' : 'Rejected' ?></span>
                        </td>
                        <td data-label="Outcome">
                            <?php if ((int) $log['duplicate'] === 1): ?>
                                <span class="badge badge--muted">Duplicate ignored</span>
                            <?php elseif ((int) $log['processed'] === 1): ?>
                                <span class="badge badge--success">Processed</span>
                            <?php else: ?>
                                <span class="badge badge--warning">Not processed</span>
                            <?php endif; ?>
                            <?php if (($log['error'] ?? '') !== ''): ?>
                                <div class="tiny muted"><?= e(substr((string) $log['error'], 0, 70)) ?></div>
                            <?php endif; ?>
                        </td>
                        <td data-label="Reference" class="tiny break"><?= e(substr((string) ($log['reference'] ?? ''), 0, 26)) ?></td>
                        <td class="actions" data-label=""><a class="btn btn--sm btn--ghost" href="<?= e(url('/admin/logs/webhooks/' . (int) $log['id'])) ?>">View</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody></table></div>
            <?= view('partials/pagination', ['paginator' => $paginator]) ?>
        <?php endif; ?>
    </div>
</div>
