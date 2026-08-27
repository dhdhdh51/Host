<?php /** @var list<array<string,mixed>> $departments @var list<array<string,mixed>> $staff */ ?>
<div style="display:grid;gap:1.25rem;grid-template-columns:minmax(0,1.4fr) minmax(0,1fr);align-items:start" class="cart-grid">
    <div class="card">
        <div class="card__head"><h2>Ticket departments</h2></div>
        <div class="card__body card__body--flush">
            <?php if ($departments === []): ?>
                <div class="empty" style="padding:2rem"><p class="mb-0">No departments. Add one on the right.</p></div>
            <?php else: ?>
                <div class="table-wrap"><table class="data stack">
                    <thead><tr><th>Name</th><th>Visible to customers</th><th>Auto-assign</th><th>Status</th><th class="actions"></th></tr></thead>
                    <tbody>
                    <?php foreach ($departments as $d): ?>
                        <?php
                        $assignee = '';
                        foreach ($staff as $s) {
                            if ((int) $s['id'] === (int) ($d['auto_assign_to'] ?? 0)) {
                                $assignee = trim(((string) $s['first_name']) . ' ' . ((string) $s['last_name']));
                            }
                        }
                        ?>
                        <tr>
                            <td data-label="Name"><strong><?= e((string) $d['name']) ?></strong>
                                <?php if (($d['email'] ?? '') !== ''): ?><div class="tiny muted"><?= e((string) $d['email']) ?></div><?php endif; ?></td>
                            <td data-label="Visible to customers"><?= (int) $d['is_public'] === 1 ? 'Yes' : 'No (internal)' ?></td>
                            <td data-label="Auto-assign" class="small"><?= $assignee !== '' ? e($assignee) : '<span class="muted">Nobody</span>' ?></td>
                            <td data-label="Status">
                                <span class="badge badge--<?= e(status_badge((string) $d['status'])) ?>"><?= e(human_status((string) $d['status'])) ?></span></td>
                            <td class="actions" data-label="">
                                <button class="btn btn--sm btn--ghost" type="button" data-modal-open="dept-modal"
                                        data-modal-heading="Edit department"
                                        data-set-id="<?= e((string) (int) $d['id']) ?>"
                                        data-set-name="<?= e((string) $d['name']) ?>"
                                        data-set-email="<?= e((string) ($d['email'] ?? '')) ?>"
                                        data-set-auto_assign_to="<?= e((string) (int) ($d['auto_assign_to'] ?? 0)) ?>"
                                        data-set-sort_order="<?= e((string) (int) $d['sort_order']) ?>"
                                        data-set-status="<?= e((string) $d['status']) ?>"
                                        data-set-is_public="<?= e((string) (int) $d['is_public']) ?>">Edit</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody></table></div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card__head"><h3>Add a department</h3></div>
        <div class="card__body">
            <form method="post" action="<?= e(url('/admin/departments')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="0">
                <div class="field"><label for="name">Name <span class="req">*</span></label>
                    <input id="name" name="name" type="text" maxlength="80" required></div>
                <div class="field"><label for="email">Department email</label>
                    <input id="email" name="email" type="email" maxlength="190">
                    <div class="hint">Informational only in this release.</div></div>
                <div class="field"><label for="auto_assign_to">Auto-assign new tickets to</label>
                    <select id="auto_assign_to" name="auto_assign_to">
                        <option value="0">Nobody</option>
                        <?php foreach ($staff as $s): ?>
                            <option value="<?= e((string) (int) $s['id']) ?>">
                                <?= e(trim(((string) $s['first_name']) . ' ' . ((string) $s['last_name']))) ?></option>
                        <?php endforeach; ?>
                    </select></div>
                <div class="form-grid">
                    <div class="field"><label for="sort_order">Sort order</label>
                        <input id="sort_order" name="sort_order" type="number" min="0" value="0"></div>
                    <div class="field"><label for="status">Status</label>
                        <select id="status" name="status"><option value="active">Active</option><option value="inactive">Inactive</option></select></div>
                </div>
                <div class="check mb-2">
                    <input id="is_public" name="is_public" type="checkbox" value="1" checked>
                    <label for="is_public">Customers can choose this department</label>
                </div>
                <button class="btn btn--block" type="submit">Add department</button>
            </form>
        </div>
    </div>
</div>

<div class="modal" id="dept-modal">
    <div class="modal__mask"></div>
    <div class="modal__panel">
        <form method="post" action="<?= e(url('/admin/departments')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="">
            <div class="modal__head"><h3 data-modal-title>Edit department</h3><button class="modal__close" type="button" data-modal-close>&times;</button></div>
            <div class="modal__body">
                <div class="field"><label for="e-name">Name <span class="req">*</span></label>
                    <input id="e-name" name="name" type="text" maxlength="80" required></div>
                <div class="field"><label for="e-email">Department email</label>
                    <input id="e-email" name="email" type="email" maxlength="190"></div>
                <div class="field"><label for="e-assign">Auto-assign to</label>
                    <select id="e-assign" name="auto_assign_to">
                        <option value="0">Nobody</option>
                        <?php foreach ($staff as $s): ?>
                            <option value="<?= e((string) (int) $s['id']) ?>">
                                <?= e(trim(((string) $s['first_name']) . ' ' . ((string) $s['last_name']))) ?></option>
                        <?php endforeach; ?>
                    </select></div>
                <div class="form-grid">
                    <div class="field"><label for="e-order">Sort order</label>
                        <input id="e-order" name="sort_order" type="number" min="0"></div>
                    <div class="field"><label for="e-status">Status</label>
                        <select id="e-status" name="status"><option value="active">Active</option><option value="inactive">Inactive</option></select></div>
                </div>
                <div class="check"><input id="e-public" name="is_public" type="checkbox" value="1">
                    <label for="e-public">Customers can choose this department</label></div>
            </div>
            <div class="modal__foot">
                <button class="btn btn--ghost" type="button" data-modal-close>Cancel</button>
                <button class="btn" type="submit">Save department</button>
            </div>
        </form>
    </div>
</div>

<style>@media (max-width: 980px) { .cart-grid { grid-template-columns: 1fr !important; } }</style>
