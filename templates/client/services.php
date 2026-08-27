<?php
/**
 * @var App\Core\Paginator $paginator
 * @var string             $status
 */
$statuses = ['' => 'All statuses', 'active' => 'Active', 'provisioning' => 'Setting up', 'pending' => 'Pending',
             'suspended' => 'Suspended', 'failed' => 'Failed', 'cancelled' => 'Cancelled', 'terminated' => 'Terminated'];
?>
<div class="card">
    <form method="get" action="<?= e(url('/client/services')) ?>" class="filters">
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
            <a class="btn btn--sm" href="<?= e(url('/hosting')) ?>">Order hosting</a>
        </div>
    </form>

    <div class="card__body card__body--flush">
        <?php if ($paginator->isEmpty()): ?>
            <div class="empty">
                <div class="empty__icon">&#127760;</div>
                <h3><?= $status !== '' ? 'No services with that status' : 'You have no hosting services yet' ?></h3>
                <p>
                    <?= $status !== ''
                        ? 'Try clearing the filter to see all of your services.'
                        : 'Once you order a plan and pay, your hosting account appears here automatically.' ?>
                </p>
                <a class="btn" href="<?= e(url($status !== '' ? '/client/services' : '/hosting')) ?>">
                    <?= $status !== '' ? 'Show all services' : 'Browse hosting plans' ?>
                </a>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data stack">
                    <thead>
                    <tr>
                        <th>Domain</th><th>Plan</th><th>Cycle</th><th>Status</th>
                        <th>Next due</th><th class="right">Amount</th><th class="actions"></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($paginator->items as $service): ?>
                        <tr>
                            <td data-label="Domain">
                                <a href="<?= e(url('/client/services/' . (int) $service['id'])) ?>">
                                    <strong><?= e((string) $service['domain']) ?></strong>
                                </a>
                            </td>
                            <td data-label="Plan"><?= e((string) ($service['product_name'] ?? '')) ?></td>
                            <td data-label="Cycle"><?= e(cycle_label((string) $service['billing_cycle'])) ?></td>
                            <td data-label="Status">
                                <span class="badge badge--<?= e(status_badge((string) $service['status'])) ?>">
                                    <?= e(human_status((string) $service['status'])) ?>
                                </span>
                            </td>
                            <td data-label="Next due"><?= e(format_date((string) ($service['next_due_date'] ?? ''))) ?></td>
                            <td data-label="Amount" class="right"><?= e(money((float) $service['amount'], (string) $service['currency'])) ?></td>
                            <td class="actions" data-label="">
                                <a class="btn btn--sm btn--ghost" href="<?= e(url('/client/services/' . (int) $service['id'])) ?>">Manage</a>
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
