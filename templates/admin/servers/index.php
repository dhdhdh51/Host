<?php
/** @var App\Core\Paginator $paginator */
use App\Core\Auth;
?>
<div class="card">
    <div class="card__head">
        <h2>CyberPanel servers</h2>
        <div class="grow"></div>
        <?php if (Auth::can('servers.manage')): ?>
            <a class="btn btn--sm" href="<?= e(url('/admin/servers/create')) ?>">Add server</a>
        <?php endif; ?>
    </div>
    <div class="card__body card__body--flush">
        <?php if ($paginator->isEmpty()): ?>
            <div class="empty">
                <div class="empty__icon">&#128421;</div>
                <h3>No servers configured</h3>
                <p>
                    Automatic provisioning needs at least one CyberPanel server with API access enabled.
                    See CYBERPANEL_SETUP.md for the exact steps.
                </p>
                <?php if (Auth::can('servers.manage')): ?>
                    <a class="btn" href="<?= e(url('/admin/servers/create')) ?>">Add your first server</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data stack">
                    <thead>
                    <tr><th>Server</th><th>Address</th><th>Status</th><th>API</th><th>Accounts</th><th class="actions"></th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($paginator->items as $server): ?>
                        <tr>
                            <td data-label="Server">
                                <a href="<?= e(url('/admin/servers/' . (int) $server['id'])) ?>">
                                    <strong><?= e((string) $server['name']) ?></strong>
                                </a>
                                <div class="tiny muted"><?= e((string) $server['panel_type']) ?></div>
                            </td>
                            <td data-label="Address" class="small">
                                <?= e((string) $server['hostname']) ?>
                                <div class="tiny muted"><?= e((string) $server['ip_address']) ?>:<?= e((string) (int) $server['port']) ?></div>
                            </td>
                            <td data-label="Status">
                                <span class="badge badge--<?= e(status_badge((string) $server['status'])) ?>">
                                    <?= e(human_status((string) $server['status'])) ?>
                                </span>
                            </td>
                            <td data-label="API">
                                <?php if ((string) $server['last_status'] === 'unknown'): ?>
                                    <span class="badge badge--muted">Never tested</span>
                                <?php else: ?>
                                    <span class="dot dot--<?= (string) $server['last_status'] === 'online' ? 'success' : 'danger' ?>"></span>
                                    <?= e(human_status((string) $server['last_status'])) ?>
                                    <div class="tiny muted"><?= e(format_date((string) ($server['last_status_at'] ?? ''), true)) ?></div>
                                <?php endif; ?>
                            </td>
                            <td data-label="Accounts">
                                <?= e((string) (int) $server['live_accounts']) ?><?= (int) $server['max_accounts'] > 0 ? ' / ' . e((string) (int) $server['max_accounts']) : '' ?>
                                <?php if ((int) $server['max_accounts'] > 0): ?>
                                    <?php $used = min(100, ((int) $server['live_accounts'] / max(1, (int) $server['max_accounts'])) * 100); ?>
                                    <div class="bar__track mt-1"><div class="bar__fill" style="width:<?= e(number_format($used, 1)) ?>%"></div></div>
                                <?php endif; ?>
                            </td>
                            <td class="actions" data-label="">
                                <a class="btn btn--sm btn--ghost" href="<?= e(url('/admin/servers/' . (int) $server['id'])) ?>">Manage</a>
                                <?php if (Auth::can('servers.manage')): ?>
                                    <form method="post" action="<?= e(url('/admin/servers/' . (int) $server['id'] . '/test')) ?>" style="display:inline">
                                        <?= csrf_field() ?>
                                        <button class="btn btn--sm btn--link" type="submit">Test</button>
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
