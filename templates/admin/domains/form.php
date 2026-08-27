<?php
/**
 * @var array<string,mixed>       $domain
 * @var list<array<string,mixed>> $services
 * @var bool                      $canManage
 */
$id = (int) $domain['id'];
?>
<p class="small"><a href="<?= e(url('/admin/domains')) ?>">&larr; All domains</a></p>

<div class="card" style="max-width:900px">
    <div class="card__head">
        <h2><?= e((string) $domain['domain']) ?></h2>
        <div class="grow"></div>
        <span class="badge badge--<?= e(status_badge((string) $domain['status'])) ?>"><?= e(human_status((string) $domain['status'])) ?></span>
    </div>
    <div class="card__body">
        <div class="alert alert--info">
            HostFlow tracks this domain but does not talk to a registrar. Register, renew and change nameservers at your
            registrar, then keep the dates here in step so expiry reporting stays accurate.
        </div>

        <form method="post" action="<?= e(url('/admin/domains/' . $id)) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="user_id" value="<?= e((string) (int) $domain['user_id']) ?>">

            <div class="form-grid">
                <div class="field"><label for="domain">Domain <span class="req">*</span></label>
                    <input id="domain" name="domain" type="text" maxlength="190" required value="<?= e((string) $domain['domain']) ?>"
                        <?= $canManage ? '' : 'readonly' ?>></div>
                <div class="field"><label for="registrar">Registrar</label>
                    <input id="registrar" name="registrar" type="text" maxlength="80" value="<?= e((string) $domain['registrar']) ?>"
                        <?= $canManage ? '' : 'readonly' ?>></div>
                <div class="field"><label for="status">Status <span class="req">*</span></label>
                    <select id="status" name="status" required <?= $canManage ? '' : 'disabled' ?>>
                        <?php foreach (['pending', 'active', 'expired', 'transferred', 'cancelled'] as $s): ?>
                            <option value="<?= e($s) ?>" <?= (string) $domain['status'] === $s ? 'selected' : '' ?>><?= e(human_status($s)) ?></option>
                        <?php endforeach; ?>
                    </select></div>
                <div class="field"><label for="service_id">Linked service</label>
                    <select id="service_id" name="service_id" <?= $canManage ? '' : 'disabled' ?>>
                        <option value="0">Not linked</option>
                        <?php foreach ($services as $s): ?>
                            <option value="<?= e((string) (int) $s['id']) ?>" <?= (int) ($domain['service_id'] ?? 0) === (int) $s['id'] ? 'selected' : '' ?>>
                                <?= e((string) $s['domain']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select></div>
                <div class="field"><label for="registration_date">Registered on</label>
                    <input id="registration_date" name="registration_date" type="date"
                           value="<?= e((string) ($domain['registration_date'] ?? '')) ?>" <?= $canManage ? '' : 'readonly' ?>></div>
                <div class="field"><label for="expiry_date">Expires on</label>
                    <input id="expiry_date" name="expiry_date" type="date"
                           value="<?= e((string) ($domain['expiry_date'] ?? '')) ?>" <?= $canManage ? '' : 'readonly' ?>></div>
                <div class="field"><label for="billing_cycle">Renewal cycle</label>
                    <select id="billing_cycle" name="billing_cycle" <?= $canManage ? '' : 'disabled' ?>>
                        <option value="annually" <?= (string) $domain['billing_cycle'] === 'annually' ? 'selected' : '' ?>>Annually</option>
                        <option value="biennially" <?= (string) $domain['billing_cycle'] === 'biennially' ? 'selected' : '' ?>>Biennially</option>
                    </select></div>
                <div class="field"><label for="amount">Renewal amount</label>
                    <input id="amount" name="amount" type="number" step="0.01" min="0"
                           value="<?= e(number_format((float) $domain['amount'], 2, '.', '')) ?>" <?= $canManage ? '' : 'readonly' ?>></div>
                <?php foreach ([1, 2, 3, 4] as $n): ?>
                    <div class="field"><label for="ns<?= e((string) $n) ?>">Nameserver <?= e((string) $n) ?></label>
                        <input id="ns<?= e((string) $n) ?>" name="nameserver<?= e((string) $n) ?>" type="text" maxlength="190"
                               value="<?= e((string) ($domain['nameserver' . $n] ?? '')) ?>" <?= $canManage ? '' : 'readonly' ?>></div>
                <?php endforeach; ?>
                <div class="field full"><label for="notes">Notes</label>
                    <textarea id="notes" name="notes" rows="3" maxlength="5000" <?= $canManage ? '' : 'readonly' ?>><?= e((string) ($domain['notes'] ?? '')) ?></textarea></div>
            </div>

            <?php if ($canManage): ?>
                <div class="check mb-2">
                    <input id="auto_renew" name="auto_renew" type="checkbox" value="1" <?= (int) $domain['auto_renew'] === 1 ? 'checked' : '' ?>>
                    <label for="auto_renew">Customer wants this domain renewed automatically</label>
                </div>
                <div class="btn-row">
                    <button class="btn" type="submit">Save domain</button>
                    <button class="btn btn--danger btn--sm" type="submit" form="del-domain">Remove record</button>
                </div>
            <?php endif; ?>
        </form>
    </div>
</div>

<?php if ($canManage): ?>
    <form method="post" id="del-domain" action="<?= e(url('/admin/domains/' . $id . '/delete')) ?>"
          data-confirm="Remove this domain record? The registration itself is unaffected.">
        <?= csrf_field() ?>
    </form>
<?php endif; ?>
