<?php /** @var App\Core\Paginator $paginator */ ?>
<div class="card">
    <div class="card__head"><h2>Order history</h2></div>
    <div class="card__body card__body--flush">
        <?php if ($paginator->isEmpty()): ?>
            <div class="empty">
                <div class="empty__icon">&#128230;</div>
                <h3>No orders yet</h3>
                <p>Your orders and their provisioning status will be listed here.</p>
                <a class="btn" href="<?= e(url('/hosting')) ?>">Browse hosting plans</a>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data stack">
                    <thead>
                    <tr><th>Order</th><th>Placed</th><th>Domains</th><th class="right">Total</th><th>Status</th><th class="actions"></th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($paginator->items as $order): ?>
                        <tr>
                            <td data-label="Order">
                                <a href="<?= e(url('/client/orders/' . (int) $order['id'])) ?>">
                                    <strong><?= e((string) $order['order_number']) ?></strong>
                                </a>
                            </td>
                            <td data-label="Placed"><?= e(format_date((string) $order['created_at'], true)) ?></td>
                            <td data-label="Domains"><?= e((string) ($order['domains'] ?? '')) ?></td>
                            <td data-label="Total" class="right"><?= e(money((float) $order['total'], (string) $order['currency'])) ?></td>
                            <td data-label="Status">
                                <span class="badge badge--<?= e(status_badge((string) $order['status'])) ?>">
                                    <?= e(human_status((string) $order['status'])) ?>
                                </span>
                            </td>
                            <td class="actions" data-label="">
                                <a class="btn btn--sm btn--ghost" href="<?= e(url('/client/orders/' . (int) $order['id'])) ?>">View</a>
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
