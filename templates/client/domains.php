<?php
/**
 * @var App\Core\Paginator $paginator
 * @var list<string>       $suggestedNs
 */
?>
<div class="card">
    <div class="card__head"><h2>Your domains</h2></div>
    <div class="card__body card__body--flush">
        <?php if ($paginator->isEmpty()): ?>
            <div class="empty">
                <div class="empty__icon">&#127760;</div>
                <h3>No domains recorded</h3>
                <p>
                    Domains you register elsewhere can still be hosted here. Once our team records a domain against your
                    account, its expiry date and nameservers appear on this page.
                </p>
                <?php if ($suggestedNs !== []): ?>
                    <p class="small">
                        Point your domain at:
                        <?php foreach ($suggestedNs as $ns): ?>
                            <code><?= e($ns) ?></code>
                        <?php endforeach; ?>
                    </p>
                <?php endif; ?>
                <a class="btn btn--ghost" href="<?= e(url('/client/tickets/new')) ?>">Ask us to add a domain</a>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data stack">
                    <thead>
                    <tr><th>Domain</th><th>Registrar</th><th>Status</th><th>Expires</th><th>Nameservers</th><th class="actions"></th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($paginator->items as $domain): ?>
                        <tr>
                            <td data-label="Domain"><strong><?= e((string) $domain['domain']) ?></strong></td>
                            <td data-label="Registrar"><?= e(ucfirst((string) $domain['registrar'])) ?></td>
                            <td data-label="Status">
                                <span class="badge badge--<?= e(status_badge((string) $domain['status'])) ?>">
                                    <?= e(human_status((string) $domain['status'])) ?>
                                </span>
                            </td>
                            <td data-label="Expires"><?= e(format_date((string) ($domain['expiry_date'] ?? ''))) ?></td>
                            <td data-label="Nameservers" class="small">
                                <?php
                                $ns = array_filter([
                                    (string) ($domain['nameserver1'] ?? ''),
                                    (string) ($domain['nameserver2'] ?? ''),
                                    (string) ($domain['nameserver3'] ?? ''),
                                    (string) ($domain['nameserver4'] ?? ''),
                                ]);
                                ?>
                                <?= $ns === [] ? '<span class="muted">Not set</span>' : e(implode(', ', $ns)) ?>
                            </td>
                            <td class="actions" data-label="">
                                <button class="btn btn--sm btn--ghost" type="button"
                                        data-modal-open="ns-modal"
                                        data-modal-heading="Nameservers for <?= e((string) $domain['domain']) ?>"
                                        data-set-domain_id="<?= e((string) (int) $domain['id']) ?>"
                                        data-set-nameserver1="<?= e((string) ($domain['nameserver1'] ?? '')) ?>"
                                        data-set-nameserver2="<?= e((string) ($domain['nameserver2'] ?? '')) ?>"
                                        data-set-nameserver3="<?= e((string) ($domain['nameserver3'] ?? '')) ?>"
                                        data-set-nameserver4="<?= e((string) ($domain['nameserver4'] ?? '')) ?>">
                                    Nameservers
                                </button>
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

<div class="modal" id="ns-modal">
    <div class="modal__mask"></div>
    <div class="modal__panel">
        <form method="post" action="<?= e(url('/client/domains/0/nameservers')) ?>" id="ns-form">
            <?= csrf_field() ?>
            <input type="hidden" name="domain_id" value="">
            <div class="modal__head">
                <h3 data-modal-title>Update nameservers</h3>
                <button class="modal__close" type="button" data-modal-close>&times;</button>
            </div>
            <div class="modal__body">
                <p class="small muted">
                    We record these for reference and our team applies them at the registrar. At least two are required.
                </p>
                <?php foreach ([1, 2, 3, 4] as $index): ?>
                    <div class="field">
                        <label for="ns<?= e((string) $index) ?>">
                            Nameserver <?= e((string) $index) ?><?= $index <= 2 ? ' <span class="req">*</span>' : '' ?>
                        </label>
                        <input id="ns<?= e((string) $index) ?>" name="nameserver<?= e((string) $index) ?>" type="text"
                               maxlength="190" placeholder="ns<?= e((string) $index) ?>.example.com"
                               <?= $index <= 2 ? 'required' : '' ?>>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="modal__foot">
                <button class="btn btn--ghost" type="button" data-modal-close>Cancel</button>
                <button class="btn" type="submit">Save nameservers</button>
            </div>
        </form>
    </div>
</div>

<script>
    // Point the form at the selected domain when the modal opens.
    document.addEventListener('click', function (event) {
        var trigger = event.target.closest('[data-set-domain_id]');
        if (!trigger) { return; }
        var form = document.getElementById('ns-form');
        var id = trigger.getAttribute('data-set-domain_id');
        if (form && id) {
            form.action = <?= json_encode(url('/client/domains/')) ?> + id + '/nameservers';
        }
    });
</script>
