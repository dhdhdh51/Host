<?php /** @var App\Core\Paginator $paginator */ ?>
<div class="card">
    <div class="card__head">
        <h2>Notifications</h2>
        <div class="grow"></div>
        <?php if (!$paginator->isEmpty()): ?>
            <form method="post" action="<?= e(url('/client/notifications/read-all')) ?>">
                <?= csrf_field() ?>
                <button class="btn btn--ghost btn--sm" type="submit">Mark all as read</button>
            </form>
        <?php endif; ?>
    </div>
    <div class="card__body card__body--flush">
        <?php if ($paginator->isEmpty()): ?>
            <div class="empty">
                <div class="empty__icon">&#128276;</div>
                <h3>Nothing here yet</h3>
                <p>Invoices, payments, activations and ticket replies are recorded here as they happen.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data stack">
                    <thead>
                    <tr><th>When</th><th>Notification</th><th class="actions"></th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($paginator->items as $notification): ?>
                        <tr style="<?= (int) $notification['is_read'] === 0 ? 'background:var(--brand-soft)' : '' ?>">
                            <td data-label="When" class="nowrap small">
                                <?= e(format_date((string) $notification['created_at'], true)) ?>
                            </td>
                            <td data-label="Notification">
                                <strong><?= e((string) $notification['title']) ?></strong>
                                <?php if (($notification['message'] ?? '') !== ''): ?>
                                    <div class="small muted"><?= e((string) $notification['message']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="actions" data-label="">
                                <?php if (($notification['url'] ?? '') !== ''): ?>
                                    <a class="btn btn--sm btn--ghost" href="<?= e(url((string) $notification['url'])) ?>">View</a>
                                <?php endif; ?>
                                <?php if ((int) $notification['is_read'] === 0): ?>
                                    <form method="post" action="<?= e(url('/client/notifications/' . (int) $notification['id'] . '/read')) ?>"
                                          style="display:inline">
                                        <?= csrf_field() ?>
                                        <button class="btn btn--sm btn--link" type="submit">Mark read</button>
                                    </form>
                                <?php endif; ?>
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
