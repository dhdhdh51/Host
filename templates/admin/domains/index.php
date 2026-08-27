<?php
/**
 * @var App\Core\Paginator $paginator
 * @var string $search @var string $status
 * @var list<array<string,mixed>> $customers
 * @var bool $canManage
 */
?>
<div class="card">
    <form method="get" action="<?= e(url('/admin/domains')) ?>" class="filters">
        <div class="field field--wide"><label for="q">Search</label>
            <input id="q" name="q" type="search" value="<?= e($search) ?>" placeholder="Domain, email or registrar"></div>
        <div class="field"><label for="status">Status</label>
            <select id="status" name="status">
                <?php foreach (['' => 'All', 'pending' => 'Pending', 'active' => 'Active', 'expired' => 'Expired',
                                'transferred' => 'Transferred', 'cancelled' => 'Cancelled'] as $v => $l): ?>
                    <option value="<?= e($v) ?>" <?= $status === $v ? 'selected' : '' ?>><?= e($l) ?></option>
                <?php endforeach; ?>
            </select></div>
        <div class="btn-row"><button class="btn btn--sm" type="submit">Search</button>
            <a class="btn btn--ghost btn--sm" href="<?= e(url('/admin/domains')) ?>">Reset</a>
            <?php if ($canManage): ?><button class="btn btn--sm" type="button" data-modal-open="domain-modal">Add domain</button><?php endif; ?>
        </div>
    </form>
    <div class="card__body card__body--flush">
        <?php if ($paginator->isEmpty()): ?>
            <div class="empty"><div class="empty__icon">&#127760;</div><h3>No domains recorded</h3>
                <p>Domain registration is managed outside HostFlow in this release. Record domains here to track expiry
                   dates and nameservers alongside the hosting they belong to.</p>
                <?php if ($canManage): ?><button class="btn" type="button" data-modal-open="domain-modal">Add a domain</button><?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-wrap"><table class="data stack">
                <thead><tr><th>Domain</th><th>Customer</th><th>Registrar</th><th>Expires</th><th>Auto renew</th><th>Status</th><th class="actions"></th></tr></thead>
                <tbody>
                <?php foreach ($paginator->items as $domain): ?>
                    <?php $daysLeft = ($domain['expiry_date'] ?? null) !== null
                        ? (int) floor((strtotime((string) $domain['expiry_date']) - time()) / 86400) : null; ?>
                    <tr>
                        <td data-label="Domain"><a href="<?= e(url('/admin/domains/' . (int) $domain['id'])) ?>"><strong><?= e((string) $domain['domain']) ?></strong></a></td>
                        <td data-label="Customer" class="small">
                            <a href="<?= e(url('/admin/customers/' . (int) $domain['user_id'])) ?>"><?= e((string) $domain['customer']) ?></a>
                            <div class="tiny muted"><?= e((string) $domain['email']) ?></div></td>
                        <td data-label="Registrar"><?= e(ucfirst((string) $domain['registrar'])) ?></td>
                        <td data-label="Expires" class="small nowrap">
                            <?= e(format_date((string) ($domain['expiry_date'] ?? ''))) ?>
                            <?php if ($daysLeft !== null && $daysLeft <= 30): ?>
                                <div class="tiny" style="color:var(--<?= $daysLeft < 0 ? 'danger' : 'warning' ?>)">
                                    <?= $daysLeft < 0 ? 'expired' : 'in ' . e((string) $daysLeft) . ' days' ?></div>
                            <?php endif; ?>
                        </td>
                        <td data-label="Auto renew"><?= (int) $domain['auto_renew'] === 1 ? 'Yes' : 'No' ?></td>
                        <td data-label="Status">
                            <span class="badge badge--<?= e(status_badge((string) $domain['status'])) ?>"><?= e(human_status((string) $domain['status'])) ?></span></td>
                        <td class="actions" data-label=""><a class="btn btn--sm btn--ghost" href="<?= e(url('/admin/domains/' . (int) $domain['id'])) ?>">Edit</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody></table></div>
            <?= view('partials/pagination', ['paginator' => $paginator]) ?>
        <?php endif; ?>
    </div>
</div>

<?php if ($canManage): ?>
<div class="modal" id="domain-modal">
    <div class="modal__mask"></div>
    <div class="modal__panel">
        <form method="post" action="<?= e(url('/admin/domains')) ?>">
            <?= csrf_field() ?>
            <div class="modal__head"><h3>Add a domain</h3><button class="modal__close" type="button" data-modal-close>&times;</button></div>
            <div class="modal__body">
                <div class="field"><label for="d-user">Customer <span class="req">*</span></label>
                    <select id="d-user" name="user_id" required>
                        <option value="">Choose a customer</option>
                        <?php foreach ($customers as $c): ?>
                            <option value="<?= e((string) (int) $c['id']) ?>">
                                <?= e(trim(((string) $c['first_name']) . ' ' . ((string) $c['last_name']))) ?> — <?= e((string) $c['email']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select></div>
                <div class="field"><label for="d-domain">Domain <span class="req">*</span></label>
                    <input id="d-domain" name="domain" type="text" maxlength="190" required placeholder="example.com" data-domain-field></div>
                <div class="form-grid">
                    <div class="field"><label for="d-registrar">Registrar</label>
                        <input id="d-registrar" name="registrar" type="text" maxlength="80" value="manual"></div>
                    <div class="field"><label for="d-status">Status <span class="req">*</span></label>
                        <select id="d-status" name="status" required>
                            <option value="active">Active</option><option value="pending">Pending</option>
                            <option value="expired">Expired</option><option value="transferred">Transferred</option>
                            <option value="cancelled">Cancelled</option>
                        </select></div>
                    <div class="field"><label for="d-reg">Registered on</label>
                        <input id="d-reg" name="registration_date" type="date"></div>
                    <div class="field"><label for="d-exp">Expires on</label>
                        <input id="d-exp" name="expiry_date" type="date"></div>
                </div>
            </div>
            <div class="modal__foot">
                <button class="btn btn--ghost" type="button" data-modal-close>Cancel</button>
                <button class="btn" type="submit">Add domain</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
