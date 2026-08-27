<?php
/**
 * @var App\Core\Paginator        $paginator
 * @var list<array<string,mixed>> $roles
 * @var int                       $selfId
 */
?>
<div style="display:grid;gap:1.25rem;grid-template-columns:minmax(0,1.6fr) minmax(0,1fr);align-items:start" class="cart-grid">
    <div>
        <div class="card">
            <div class="card__head"><h2>Staff accounts</h2></div>
            <div class="card__body card__body--flush">
                <div class="table-wrap">
                    <table class="data stack">
                        <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Last sign-in</th><th class="actions"></th></tr></thead>
                        <tbody>
                        <?php foreach ($paginator->items as $staff): ?>
                            <tr>
                                <td data-label="Name">
                                    <strong><?= e(trim(((string) $staff['first_name']) . ' ' . ((string) $staff['last_name']))) ?></strong>
                                    <?php if ((int) $staff['id'] === $selfId): ?><span class="badge badge--info">You</span><?php endif; ?>
                                </td>
                                <td data-label="Email" class="small"><?= e((string) $staff['email']) ?></td>
                                <td data-label="Role">
                                    <?= e((string) ($staff['role_name'] ?? 'None')) ?>
                                    <?php if ((string) ($staff['role_slug'] ?? '') === 'super-admin'): ?>
                                        <div class="tiny muted">Full access</div>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Status">
                                    <span class="badge badge--<?= e(status_badge((string) $staff['status'])) ?>"><?= e(human_status((string) $staff['status'])) ?></span>
                                </td>
                                <td data-label="Last sign-in" class="small nowrap"><?= e(format_date((string) ($staff['last_login_at'] ?? ''), true)) ?></td>
                                <td class="actions" data-label="">
                                    <button class="btn btn--sm btn--ghost" type="button" data-modal-open="staff-modal"
                                            data-modal-heading="Edit staff account"
                                            data-set-first_name="<?= e((string) $staff['first_name']) ?>"
                                            data-set-last_name="<?= e((string) $staff['last_name']) ?>"
                                            data-set-email="<?= e((string) $staff['email']) ?>"
                                            data-set-role_id="<?= e((string) (int) ($staff['role_id'] ?? 0)) ?>"
                                            data-set-status="<?= e((string) $staff['status']) ?>"
                                            data-staff-id="<?= e((string) (int) $staff['id']) ?>">Edit</button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?= view('partials/pagination', ['paginator' => $paginator]) ?>
            </div>
        </div>

        <div class="card">
            <div class="card__head"><h2>Roles &amp; permissions</h2></div>
            <div class="card__body card__body--flush">
                <div class="table-wrap">
                    <table class="data stack">
                        <thead><tr><th>Role</th><th>Description</th><th class="actions"></th></tr></thead>
                        <tbody>
                        <?php foreach ($roles as $role): ?>
                            <tr>
                                <td data-label="Role"><strong><?= e((string) $role['name']) ?></strong>
                                    <div class="tiny muted"><code><?= e((string) $role['slug']) ?></code></div></td>
                                <td data-label="Description" class="small"><?= e((string) ($role['description'] ?? '')) ?></td>
                                <td class="actions" data-label="">
                                    <?php if ((string) $role['slug'] === 'super-admin'): ?>
                                        <span class="badge badge--muted">All permissions</span>
                                    <?php else: ?>
                                        <a class="btn btn--sm btn--ghost" href="<?= e(url('/admin/roles/' . (int) $role['id'])) ?>">Edit permissions</a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card__head"><h3>Add a staff account</h3></div>
        <div class="card__body">
            <form method="post" action="<?= e(url('/admin/staff')) ?>">
                <?= csrf_field() ?>
                <div class="field"><label for="first_name">First name <span class="req">*</span></label>
                    <input id="first_name" name="first_name" type="text" maxlength="60" required></div>
                <div class="field"><label for="last_name">Last name <span class="req">*</span></label>
                    <input id="last_name" name="last_name" type="text" maxlength="60" required></div>
                <div class="field"><label for="email">Email <span class="req">*</span></label>
                    <input id="email" name="email" type="email" maxlength="190" required></div>
                <div class="field"><label for="password">Password <span class="req">*</span></label>
                    <input id="password" name="password" type="password" autocomplete="new-password" required>
                    <div class="hint">Minimum 10 characters with upper case, lower case, a number and a symbol.</div></div>
                <div class="field"><label for="role_id">Role <span class="req">*</span></label>
                    <select id="role_id" name="role_id" required>
                        <?php foreach ($roles as $role): ?>
                            <option value="<?= e((string) (int) $role['id']) ?>"><?= e((string) $role['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="hint">Only the super administrator role grants unrestricted access.</div></div>
                <div class="check mb-2">
                    <input id="send_welcome" name="send_welcome" type="checkbox" value="1">
                    <label for="send_welcome">Send a welcome email</label>
                </div>
                <button class="btn btn--block" type="submit">Create staff account</button>
            </form>
        </div>
    </div>
</div>

<div class="modal" id="staff-modal">
    <div class="modal__mask"></div>
    <div class="modal__panel">
        <form method="post" action="<?= e(url('/admin/staff/0')) ?>" id="staff-form">
            <?= csrf_field() ?>
            <div class="modal__head"><h3 data-modal-title>Edit staff account</h3><button class="modal__close" type="button" data-modal-close>&times;</button></div>
            <div class="modal__body">
                <div class="form-grid">
                    <div class="field"><label for="e-first">First name <span class="req">*</span></label>
                        <input id="e-first" name="first_name" type="text" maxlength="60" required></div>
                    <div class="field"><label for="e-last">Last name <span class="req">*</span></label>
                        <input id="e-last" name="last_name" type="text" maxlength="60" required></div>
                    <div class="field full"><label for="e-email">Email <span class="req">*</span></label>
                        <input id="e-email" name="email" type="email" maxlength="190" required></div>
                    <div class="field"><label for="e-role">Role <span class="req">*</span></label>
                        <select id="e-role" name="role_id" required>
                            <?php foreach ($roles as $role): ?>
                                <option value="<?= e((string) (int) $role['id']) ?>"><?= e((string) $role['name']) ?></option>
                            <?php endforeach; ?>
                        </select></div>
                    <div class="field"><label for="e-status">Status <span class="req">*</span></label>
                        <select id="e-status" name="status" required>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                            <option value="suspended">Suspended</option>
                        </select></div>
                    <div class="field full"><label for="e-password">New password</label>
                        <input id="e-password" name="password" type="password" autocomplete="new-password">
                        <div class="hint">Leave blank to keep the current password.</div></div>
                </div>
            </div>
            <div class="modal__foot">
                <button class="btn btn--ghost" type="button" data-modal-close>Cancel</button>
                <button class="btn" type="submit">Save account</button>
            </div>
        </form>
    </div>
</div>

<script>
    document.addEventListener('click', function (event) {
        var trigger = event.target.closest('[data-staff-id]');
        if (!trigger) { return; }
        var form = document.getElementById('staff-form');
        if (form) { form.action = <?= json_encode(url('/admin/staff/')) ?> + trigger.getAttribute('data-staff-id'); }
    });
</script>

<style>@media (max-width: 980px) { .cart-grid { grid-template-columns: 1fr !important; } }</style>
