<?php
/**
 * @var list<array<string,mixed>> $rules
 * @var bool                      $enabled
 * @var array{amount:float,rate:float,inclusive:bool,breakdown:list<array{name:string,rate:float,amount:float}>} $preview
 */
?>
<?php if (!$enabled): ?>
    <div class="alert alert--warning">
        <strong>Tax calculation is switched off.</strong> These rules are ignored until you enable it in
        <a href="<?= e(url('/admin/settings/tax')) ?>">Settings &rarr; Tax</a>.
    </div>
<?php endif; ?>

<div style="display:grid;gap:1.25rem;grid-template-columns:minmax(0,1.5fr) minmax(0,1fr);align-items:start" class="cart-grid">
    <div class="card">
        <div class="card__head"><h2>Tax rules</h2></div>
        <div class="card__body card__body--flush">
            <?php if ($rules === []): ?>
                <div class="empty" style="padding:2rem">
                    <p class="mb-0">No tax rules. Add one on the right, or leave empty to sell without tax.</p>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data stack">
                        <thead><tr><th>Name</th><th class="right">Rate</th><th>Applies to</th><th>Mode</th><th>Status</th><th class="actions"></th></tr></thead>
                        <tbody>
                        <?php foreach ($rules as $rule): ?>
                            <tr>
                                <td data-label="Name"><strong><?= e((string) $rule['name']) ?></strong>
                                    <div class="tiny muted">priority <?= e((string) (int) $rule['priority']) ?></div>
                                </td>
                                <td data-label="Rate" class="right"><?= e(rtrim(rtrim(number_format((float) $rule['rate'], 3), '0'), '.')) ?>%</td>
                                <td data-label="Applies to" class="small">
                                    <?= e(($rule['country'] ?? '') !== '' ? (string) $rule['country'] : 'Any country') ?>
                                    <?php if (($rule['state'] ?? '') !== ''): ?>
                                        <div class="tiny muted"><?= e((string) $rule['state']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Mode" class="small">
                                    <?= (int) $rule['inclusive'] === 1 ? 'Inclusive' : 'Exclusive' ?>
                                    <?php if ((int) $rule['compound'] === 1): ?><div class="tiny muted">Compound</div><?php endif; ?>
                                </td>
                                <td data-label="Status">
                                    <span class="badge badge--<?= e(status_badge((string) $rule['status'])) ?>"><?= e(human_status((string) $rule['status'])) ?></span>
                                </td>
                                <td class="actions" data-label="">
                                    <button class="btn btn--sm btn--ghost" type="button" data-modal-open="tax-modal"
                                            data-modal-heading="Edit tax rule"
                                            data-set-id="<?= e((string) (int) $rule['id']) ?>"
                                            data-set-name="<?= e((string) $rule['name']) ?>"
                                            data-set-rate="<?= e(number_format((float) $rule['rate'], 3, '.', '')) ?>"
                                            data-set-country="<?= e((string) ($rule['country'] ?? '')) ?>"
                                            data-set-state="<?= e((string) ($rule['state'] ?? '')) ?>"
                                            data-set-priority="<?= e((string) (int) $rule['priority']) ?>"
                                            data-set-status="<?= e((string) $rule['status']) ?>"
                                            data-set-inclusive="<?= e((string) (int) $rule['inclusive']) ?>"
                                            data-set-compound="<?= e((string) (int) $rule['compound']) ?>">Edit</button>
                                    <form method="post" action="<?= e(url('/admin/taxes/' . (int) $rule['id'] . '/delete')) ?>"
                                          style="display:inline" data-confirm="Delete this tax rule? Existing invoices keep their tax.">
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
            Rules are matched against the customer's billing country and state, most specific first, and applied in
            priority order. Tax is always recalculated server-side at checkout and at renewal.
        </div>
    </div>

    <div>
        <div class="card">
            <div class="card__head"><h3>Add a tax rule</h3></div>
            <div class="card__body">
                <form method="post" action="<?= e(url('/admin/taxes')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="0">
                    <div class="field">
                        <label for="name">Name <span class="req">*</span></label>
                        <input id="name" name="name" type="text" maxlength="80" required placeholder="GST 18%">
                    </div>
                    <div class="form-grid">
                        <div class="field">
                            <label for="rate">Rate % <span class="req">*</span></label>
                            <input id="rate" name="rate" type="number" step="0.001" min="0" max="100" required placeholder="18">
                        </div>
                        <div class="field">
                            <label for="priority">Priority</label>
                            <input id="priority" name="priority" type="number" min="1" max="99" value="1">
                        </div>
                        <div class="field">
                            <label for="country">Country code</label>
                            <input id="country" name="country" type="text" maxlength="2" placeholder="IN">
                            <div class="hint">Empty = any country.</div>
                        </div>
                        <div class="field">
                            <label for="state">State</label>
                            <input id="state" name="state" type="text" maxlength="90">
                            <div class="hint">Empty = any state.</div>
                        </div>
                    </div>
                    <div class="check mb-1">
                        <input id="inclusive" name="inclusive" type="checkbox" value="1">
                        <label for="inclusive">Prices already include this tax</label>
                    </div>
                    <div class="check mb-1">
                        <input id="compound" name="compound" type="checkbox" value="1">
                        <label for="compound">Compound on top of earlier rules</label>
                    </div>
                    <div class="field">
                        <label for="tax-status">Status</label>
                        <select id="tax-status" name="status"><option value="active">Active</option><option value="inactive">Inactive</option></select>
                    </div>
                    <button class="btn btn--block" type="submit">Add rule</button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card__head"><h3>Worked example</h3></div>
            <div class="card__body">
                <p class="small muted">On a <?= e(money(1000.00)) ?> order using the default tax country:</p>
                <?php if ($preview['breakdown'] === []): ?>
                    <p class="small mb-0">No rule matches, so no tax would be charged.</p>
                <?php else: ?>
                    <table class="kv">
                        <tbody>
                        <?php foreach ($preview['breakdown'] as $entry): ?>
                            <tr><th><?= e($entry['name']) ?> (<?= e(rtrim(rtrim(number_format($entry['rate'], 3), '0'), '.')) ?>%)</th>
                                <td class="right"><?= e(money($entry['amount'])) ?></td></tr>
                        <?php endforeach; ?>
                        <tr><th><strong>Total tax</strong></th><td class="right"><strong><?= e(money($preview['amount'])) ?></strong></td></tr>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="modal" id="tax-modal">
    <div class="modal__mask"></div>
    <div class="modal__panel">
        <form method="post" action="<?= e(url('/admin/taxes')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="">
            <div class="modal__head"><h3 data-modal-title>Edit tax rule</h3><button class="modal__close" type="button" data-modal-close>&times;</button></div>
            <div class="modal__body">
                <div class="field">
                    <label for="e-name">Name <span class="req">*</span></label>
                    <input id="e-name" name="name" type="text" maxlength="80" required>
                </div>
                <div class="form-grid">
                    <div class="field"><label for="e-rate">Rate %</label><input id="e-rate" name="rate" type="number" step="0.001" min="0" max="100" required></div>
                    <div class="field"><label for="e-priority">Priority</label><input id="e-priority" name="priority" type="number" min="1" max="99"></div>
                    <div class="field"><label for="e-country">Country code</label><input id="e-country" name="country" type="text" maxlength="2"></div>
                    <div class="field"><label for="e-state">State</label><input id="e-state" name="state" type="text" maxlength="90"></div>
                </div>
                <div class="check mb-1"><input id="e-inclusive" name="inclusive" type="checkbox" value="1"><label for="e-inclusive">Prices include this tax</label></div>
                <div class="check mb-1"><input id="e-compound" name="compound" type="checkbox" value="1"><label for="e-compound">Compound</label></div>
                <div class="field">
                    <label for="e-status">Status</label>
                    <select id="e-status" name="status"><option value="active">Active</option><option value="inactive">Inactive</option></select>
                </div>
            </div>
            <div class="modal__foot">
                <button class="btn btn--ghost" type="button" data-modal-close>Cancel</button>
                <button class="btn" type="submit">Save rule</button>
            </div>
        </form>
    </div>
</div>

<style>@media (max-width: 980px) { .cart-grid { grid-template-columns: 1fr !important; } }</style>
