<?php
/**
 * @var array{active:int,pending_orders:int,unpaid_invoices:int,total_paid:float,open_tickets:int,renewals:int} $stats
 * @var list<array<string,mixed>> $recentServices
 * @var list<array<string,mixed>> $renewals
 * @var list<array<string,mixed>> $unpaid
 * @var list<array<string,mixed>> $recentInvoices
 * @var list<array<string,mixed>> $recentOrders
 * @var list<array<string,mixed>> $transactions
 * @var list<array<string,mixed>> $tickets
 * @var list<array<string,mixed>> $notifications
 */
?>
<div class="stats">
    <a class="stat stat--success" href="<?= e(url('/client/services?status=active')) ?>">
        <div class="stat__label">Active services</div>
        <div class="stat__value"><?= e((string) $stats['active']) ?></div>
        <div class="stat__hint">Hosting accounts online</div>
    </a>
    <a class="stat <?= $stats['unpaid_invoices'] > 0 ? 'stat--danger' : '' ?>" href="<?= e(url('/client/invoices?status=unpaid')) ?>">
        <div class="stat__label">Unpaid invoices</div>
        <div class="stat__value"><?= e((string) $stats['unpaid_invoices']) ?></div>
        <div class="stat__hint"><?= $stats['unpaid_invoices'] > 0 ? 'Pay to avoid interruption' : 'Nothing outstanding' ?></div>
    </a>
    <a class="stat stat--warning" href="<?= e(url('/client/orders')) ?>">
        <div class="stat__label">Pending orders</div>
        <div class="stat__value"><?= e((string) $stats['pending_orders']) ?></div>
        <div class="stat__hint">Awaiting payment or setup</div>
    </a>
    <div class="stat stat--accent">
        <div class="stat__label">Total paid</div>
        <div class="stat__value"><?= e(money($stats['total_paid'])) ?></div>
        <div class="stat__hint">Lifetime with us</div>
    </div>
    <a class="stat" href="<?= e(url('/client/services')) ?>">
        <div class="stat__label">Upcoming renewals</div>
        <div class="stat__value"><?= e((string) $stats['renewals']) ?></div>
        <div class="stat__hint">Next 30 days</div>
    </a>
    <a class="stat" href="<?= e(url('/client/tickets')) ?>">
        <div class="stat__label">Open tickets</div>
        <div class="stat__value"><?= e((string) $stats['open_tickets']) ?></div>
        <div class="stat__hint">Conversations with support</div>
    </a>
</div>

<?php if ($unpaid !== []): ?>
    <div class="card">
        <div class="card__head">
            <h2>Action needed</h2>
            <div class="grow"></div>
            <a class="btn btn--sm" href="<?= e(url('/client/invoices')) ?>">All invoices</a>
        </div>
        <div class="card__body card__body--flush">
            <div class="table-wrap">
                <table class="data stack">
                    <thead>
                    <tr><th>Invoice</th><th>Due</th><th class="right">Balance</th><th>Status</th><th class="actions"></th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($unpaid as $invoice): ?>
                        <tr>
                            <td data-label="Invoice"><strong><?= e((string) $invoice['invoice_number']) ?></strong></td>
                            <td data-label="Due"><?= e(format_date((string) $invoice['due_date'])) ?></td>
                            <td data-label="Balance" class="right">
                                <?= e(money((float) $invoice['balance'], (string) $invoice['currency'])) ?>
                            </td>
                            <td data-label="Status">
                                <span class="badge badge--<?= e(status_badge((string) $invoice['status'])) ?>">
                                    <?= e(human_status((string) $invoice['status'])) ?>
                                </span>
                            </td>
                            <td class="actions" data-label="">
                                <a class="btn btn--sm" href="<?= e(url('/client/invoices/' . (int) $invoice['id'])) ?>">Pay now</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<div style="display:grid;gap:1.25rem;grid-template-columns:minmax(0,1.5fr) minmax(0,1fr);align-items:start" class="cart-grid">
    <div>
        <div class="card">
            <div class="card__head">
                <h2>Your services</h2>
                <div class="grow"></div>
                <a class="btn btn--ghost btn--sm" href="<?= e(url('/client/services')) ?>">View all</a>
            </div>
            <div class="card__body card__body--flush">
                <?php if ($recentServices === []): ?>
                    <div class="empty">
                        <div class="empty__icon">&#127760;</div>
                        <h3>No hosting yet</h3>
                        <p>Choose a plan and your account is created automatically once payment is confirmed.</p>
                        <a class="btn" href="<?= e(url('/hosting')) ?>">Browse hosting plans</a>
                    </div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data stack">
                            <thead>
                            <tr><th>Domain</th><th>Plan</th><th>Status</th><th>Next due</th><th class="actions"></th></tr>
                            </thead>
                            <tbody>
                            <?php foreach ($recentServices as $service): ?>
                                <tr>
                                    <td data-label="Domain"><strong><?= e((string) $service['domain']) ?></strong></td>
                                    <td data-label="Plan"><?= e((string) ($service['product_name'] ?? '')) ?></td>
                                    <td data-label="Status">
                                        <span class="badge badge--<?= e(status_badge((string) $service['status'])) ?>">
                                            <?= e(human_status((string) $service['status'])) ?>
                                        </span>
                                    </td>
                                    <td data-label="Next due"><?= e(format_date((string) ($service['next_due_date'] ?? ''))) ?></td>
                                    <td class="actions" data-label="">
                                        <a class="btn btn--sm btn--ghost" href="<?= e(url('/client/services/' . (int) $service['id'])) ?>">Manage</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card__head">
                <h2>Recent invoices</h2>
                <div class="grow"></div>
                <a class="btn btn--ghost btn--sm" href="<?= e(url('/client/invoices')) ?>">View all</a>
            </div>
            <div class="card__body card__body--flush">
                <?php if ($recentInvoices === []): ?>
                    <div class="empty"><p>No invoices yet.</p></div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data stack">
                            <thead>
                            <tr><th>Invoice</th><th>Issued</th><th class="right">Total</th><th>Status</th><th class="actions"></th></tr>
                            </thead>
                            <tbody>
                            <?php foreach ($recentInvoices as $invoice): ?>
                                <tr>
                                    <td data-label="Invoice"><?= e((string) $invoice['invoice_number']) ?></td>
                                    <td data-label="Issued"><?= e(format_date((string) $invoice['created_at'])) ?></td>
                                    <td data-label="Total" class="right"><?= e(money((float) $invoice['total'], (string) $invoice['currency'])) ?></td>
                                    <td data-label="Status">
                                        <span class="badge badge--<?= e(status_badge((string) $invoice['status'])) ?>">
                                            <?= e(human_status((string) $invoice['status'])) ?>
                                        </span>
                                    </td>
                                    <td class="actions" data-label="">
                                        <a class="btn btn--sm btn--ghost" href="<?= e(url('/client/invoices/' . (int) $invoice['id'])) ?>">Open</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div>
        <div class="card">
            <div class="card__head"><h2>Notifications</h2></div>
            <div class="card__body">
                <?php if ($notifications === []): ?>
                    <p class="small muted mb-0">Nothing new. Account activity shows up here.</p>
                <?php else: ?>
                    <ul class="timeline">
                        <?php foreach ($notifications as $notification): ?>
                            <li class="<?= (int) $notification['is_read'] === 0 ? 'is-info' : '' ?>">
                                <span class="timeline__time"><?= e(format_date((string) $notification['created_at'], true)) ?></span>
                                <span class="timeline__text">
                                    <?php if (($notification['url'] ?? '') !== ''): ?>
                                        <a href="<?= e(url((string) $notification['url'])) ?>"><?= e((string) $notification['title']) ?></a>
                                    <?php else: ?>
                                        <strong><?= e((string) $notification['title']) ?></strong>
                                    <?php endif; ?>
                                    <?php if (($notification['message'] ?? '') !== ''): ?>
                                        <div class="tiny muted"><?= e((string) $notification['message']) ?></div>
                                    <?php endif; ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <a class="btn btn--ghost btn--sm btn--block mt-2" href="<?= e(url('/client/notifications')) ?>">All notifications</a>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($renewals !== []): ?>
            <div class="card">
                <div class="card__head"><h2>Upcoming renewals</h2></div>
                <div class="card__body">
                    <table class="kv">
                        <tbody>
                        <?php foreach ($renewals as $renewal): ?>
                            <tr>
                                <th>
                                    <a href="<?= e(url('/client/services/' . (int) $renewal['id'])) ?>"><?= e((string) $renewal['domain']) ?></a>
                                    <div class="tiny muted"><?= e(cycle_label((string) $renewal['billing_cycle'])) ?></div>
                                </th>
                                <td class="right">
                                    <?= e(format_date((string) $renewal['next_due_date'])) ?>
                                    <div class="tiny muted"><?= e(money((float) $renewal['amount'], (string) $renewal['currency'])) ?></div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($transactions !== []): ?>
            <div class="card">
                <div class="card__head"><h2>Recent transactions</h2></div>
                <div class="card__body">
                    <table class="kv">
                        <tbody>
                        <?php foreach ($transactions as $payment): ?>
                            <tr>
                                <th>
                                    <?= e(format_date((string) ($payment['paid_at'] ?? ''))) ?>
                                    <div class="tiny muted"><?= e(ucfirst((string) $payment['gateway'])) ?></div>
                                </th>
                                <td class="right">
                                    <strong><?= e(money((float) $payment['amount'], (string) $payment['currency'])) ?></strong>
                                    <div class="tiny">
                                        <a href="<?= e(url('/client/invoices/' . (int) $payment['invoice_id'])) ?>">
                                            <?= e((string) $payment['invoice_number']) ?>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($tickets !== []): ?>
            <div class="card">
                <div class="card__head">
                    <h2>Support</h2>
                    <div class="grow"></div>
                    <a class="btn btn--ghost btn--sm" href="<?= e(url('/client/tickets/new')) ?>">New ticket</a>
                </div>
                <div class="card__body">
                    <table class="kv">
                        <tbody>
                        <?php foreach ($tickets as $ticket): ?>
                            <tr>
                                <th>
                                    <a href="<?= e(url('/client/tickets/' . (int) $ticket['id'])) ?>">
                                        <?= e((string) $ticket['subject']) ?>
                                    </a>
                                    <div class="tiny muted"><?= e((string) $ticket['ticket_number']) ?></div>
                                </th>
                                <td class="right">
                                    <span class="badge badge--<?= e(status_badge((string) $ticket['status'])) ?>">
                                        <?= e(human_status((string) $ticket['status'])) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<style>
    @media (max-width: 980px) { .cart-grid { grid-template-columns: 1fr !important; } }
</style>
