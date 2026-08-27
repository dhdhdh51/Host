<?php
/**
 * @var App\Core\Paginator $paginator
 * @var string             $search
 * @var string             $gateway
 * @var list<string>       $gateways
 * @var list<array{gateway:string,c:int,total:float}> $byGateway
 */
?>
<?php if ($byGateway !== []): ?>
    <div class="stats">
        <?php foreach ($byGateway as $row): ?>
            <div class="stat">
                <div class="stat__label"><?= e(ucfirst((string) $row['gateway'])) ?> (90 days)</div>
                <div class="stat__value"><?= e(money((float) $row['total'])) ?></div>
                <div class="stat__hint"><?= e((string) $row['c']) ?> payment(s)</div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="card">
    <form method="get" action="<?= e(url('/admin/payments')) ?>" class="filters">
        <div class="field field--wide">
            <label for="q">Search</label>
            <input id="q" name="q" type="search" value="<?= e($search) ?>" placeholder="Transaction id, invoice number or email">
        </div>
        <div class="field">
            <label for="gateway">Gateway</label>
            <select id="gateway" name="gateway">
                <option value="">All gateways</option>
                <?php foreach ($gateways as $key): ?>
                    <option value="<?= e($key) ?>" <?= $gateway === $key ? 'selected' : '' ?>><?= e(ucfirst($key)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="btn-row">
            <button class="btn btn--sm" type="submit">Search</button>
            <a class="btn btn--ghost btn--sm" href="<?= e(url('/admin/payments')) ?>">Reset</a>
        </div>
    </form>
    <div class="card__body card__body--flush">
        <?php if ($paginator->isEmpty()): ?>
            <div class="empty">
                <div class="empty__icon">&#128179;</div>
                <h3>No payments found</h3>
                <p>Payments recorded by a gateway webhook or by staff appear here.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data stack">
                    <thead>
                    <tr><th>Date</th><th>Customer</th><th>Invoice</th><th>Gateway</th><th>Reference</th>
                        <th class="right">Amount</th><th>Status</th><th class="actions"></th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($paginator->items as $payment): ?>
                        <tr>
                            <td data-label="Date" class="small nowrap"><?= e(format_date((string) ($payment['paid_at'] ?? $payment['created_at']), true)) ?></td>
                            <td data-label="Customer" class="small">
                                <a href="<?= e(url('/admin/customers/' . (int) $payment['user_id'])) ?>"><?= e((string) $payment['customer']) ?></a>
                                <div class="tiny muted"><?= e((string) $payment['email']) ?></div>
                            </td>
                            <td data-label="Invoice">
                                <a href="<?= e(url('/admin/invoices/' . (int) $payment['invoice_id'])) ?>"><?= e((string) $payment['invoice_number']) ?></a>
                            </td>
                            <td data-label="Gateway"><?= e(ucfirst((string) $payment['gateway'])) ?></td>
                            <td data-label="Reference" class="small break"><code><?= e(substr((string) $payment['transaction_id'], 0, 28)) ?></code></td>
                            <td data-label="Amount" class="right">
                                <?= e(money((float) $payment['amount'], (string) $payment['currency'])) ?>
                                <?php if ((float) $payment['refunded_amount'] > 0): ?>
                                    <div class="tiny" style="color:var(--danger)">&minus;<?= e(money((float) $payment['refunded_amount'], (string) $payment['currency'])) ?></div>
                                <?php endif; ?>
                            </td>
                            <td data-label="Status">
                                <span class="badge badge--<?= e(status_badge((string) $payment['status'])) ?>">
                                    <?= e(human_status((string) $payment['status'])) ?>
                                </span>
                            </td>
                            <td class="actions" data-label="">
                                <a class="btn btn--sm btn--ghost" href="<?= e(url('/admin/payments/' . (int) $payment['id'])) ?>">Open</a>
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
