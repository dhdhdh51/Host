<?php
/**
 * @var array<string,int>   $customers
 * @var array<string,int>   $services
 * @var array<string,int>   $orders
 * @var array<string,mixed> $invoices
 * @var array<string,int>   $tickets
 * @var array<string,int>   $provisioning
 * @var list<array<string,mixed>> $servers
 * @var int                 $activeServers
 * @var array{percent:float,direction:string} $growth
 * @var array<string,mixed> $charts
 * @var list<array<string,mixed>> $activity
 * @var list<array<string,mixed>> $apiFailures
 * @var list<array<string,mixed>> $lastCron
 */

use App\Core\Auth;

$lineSeries = static function (array $rows, string $labelKey, string $valueKey): string {
    $points = [];
    foreach ($rows as $row) {
        $points[] = ['l' => date('j M', strtotime((string) $row[$labelKey]) ?: time()), 'v' => (float) $row[$valueKey]];
    }

    return (string) json_encode($points);
};
?>
<?php if ($provisioning['failed'] > 0): ?>
    <div class="alert alert--error">
        <strong><?= e((string) $provisioning['failed']) ?> provisioning job(s) need attention.</strong>
        Customer payments are unaffected - the hosting accounts simply have not been created yet.
        <a href="<?= e(url('/admin/provisioning?status=failed')) ?>">Review the queue</a>.
    </div>
<?php endif; ?>

<?php if ($servers === []): ?>
    <div class="alert alert--warning">
        <strong>No CyberPanel server is configured yet.</strong>
        Automatic provisioning cannot run until you add one.
        <a href="<?= e(url('/admin/servers/create')) ?>">Add a server</a>.
    </div>
<?php endif; ?>

<div class="stats">
    <div class="stat stat--accent">
        <div class="stat__label">Revenue this month</div>
        <div class="stat__value"><?= e(money((float) $invoices['revenue_this_month'])) ?></div>
        <div class="stat__hint">
            <span class="trend trend--<?= e($growth['direction']) ?>">
                <?= $growth['direction'] === 'up' ? '&uarr;' : ($growth['direction'] === 'down' ? '&darr;' : '&rarr;') ?>
                <?= e(number_format($growth['percent'], 1)) ?>%
            </span>
            vs last month (<?= e(money((float) $invoices['revenue_last_month'])) ?>)
        </div>
    </div>
    <a class="stat" href="<?= e(url('/admin/customers')) ?>">
        <div class="stat__label">Customers</div>
        <div class="stat__value"><?= e(number_format($customers['total'])) ?></div>
        <div class="stat__hint"><?= e((string) $customers['new_this_month']) ?> new this month</div>
    </a>
    <a class="stat stat--success" href="<?= e(url('/admin/services?status=active')) ?>">
        <div class="stat__label">Active services</div>
        <div class="stat__value"><?= e(number_format($services['active'])) ?></div>
        <div class="stat__hint"><?= e((string) $services['suspended']) ?> suspended</div>
    </a>
    <a class="stat stat--warning" href="<?= e(url('/admin/orders?status=pending')) ?>">
        <div class="stat__label">Pending orders</div>
        <div class="stat__value"><?= e(number_format($orders['pending'] + $orders['awaiting_payment'])) ?></div>
        <div class="stat__hint"><?= e((string) $orders['today']) ?> placed today</div>
    </a>
    <a class="stat <?= (float) $invoices['outstanding'] > 0 ? 'stat--danger' : '' ?>" href="<?= e(url('/admin/invoices?status=overdue')) ?>">
        <div class="stat__label">Outstanding</div>
        <div class="stat__value"><?= e(money((float) $invoices['outstanding'])) ?></div>
        <div class="stat__hint"><?= e((string) $invoices['overdue']) ?> overdue invoice(s)</div>
    </a>
    <a class="stat" href="<?= e(url('/admin/tickets?status=awaiting_staff')) ?>">
        <div class="stat__label">Tickets awaiting reply</div>
        <div class="stat__value"><?= e(number_format($tickets['awaiting_staff'])) ?></div>
        <div class="stat__hint"><?= e((string) $tickets['unassigned']) ?> unassigned</div>
    </a>
    <a class="stat <?= $provisioning['failed'] > 0 ? 'stat--danger' : '' ?>" href="<?= e(url('/admin/provisioning')) ?>">
        <div class="stat__label">Provisioning queue</div>
        <div class="stat__value"><?= e(number_format($provisioning['queued'] + $provisioning['retrying'])) ?></div>
        <div class="stat__hint"><?= e((string) $provisioning['failed']) ?> failed</div>
    </a>
    <a class="stat" href="<?= e(url('/admin/servers')) ?>">
        <div class="stat__label">Active servers</div>
        <div class="stat__value"><?= e((string) $activeServers) ?></div>
        <div class="stat__hint"><?= e((string) count($servers)) ?> configured</div>
    </a>
</div>

<div class="chart-grid">
    <div class="card">
        <div class="card__head"><h2>Revenue, last 30 days</h2></div>
        <div class="card__body">
            <div class="chart">
                <canvas data-chart="line" data-series="<?= e($lineSeries($charts['revenue'], 'd', 'total')) ?>"
                        aria-label="Daily revenue chart"></canvas>
            </div>
            <div class="chart__legend"><span><i style="background:#4f46e5"></i>Net payments received per day</span></div>
        </div>
    </div>

    <div class="card">
        <div class="card__head"><h2>New customers, last 30 days</h2></div>
        <div class="card__body">
            <div class="chart">
                <canvas data-chart="line" data-series="<?= e($lineSeries($charts['customers'], 'd', 'c')) ?>"
                        aria-label="New customers chart"></canvas>
            </div>
            <div class="chart__legend"><span><i style="background:#4f46e5"></i>Registrations per day</span></div>
        </div>
    </div>

    <div class="card">
        <div class="card__head"><h2>Orders, last 30 days</h2></div>
        <div class="card__body">
            <div class="chart">
                <canvas data-chart="line" data-series="<?= e($lineSeries($charts['orders'], 'd', 'c')) ?>"
                        aria-label="Orders chart"></canvas>
            </div>
            <div class="chart__legend"><span><i style="background:#4f46e5"></i>Orders placed per day</span></div>
        </div>
    </div>

    <div class="card">
        <div class="card__head"><h2>Payment methods, last 90 days</h2></div>
        <div class="card__body">
            <?php if ($charts['gateways'] === []): ?>
                <p class="small muted mb-0">No payments recorded yet.</p>
            <?php else: ?>
                <?php
                $gatewayTotal = 0.0;
                foreach ($charts['gateways'] as $row) {
                    $gatewayTotal += (float) $row['total'];
                }
                ?>
                <div class="bars">
                    <?php foreach ($charts['gateways'] as $row): ?>
                        <?php $share = $gatewayTotal > 0 ? ((float) $row['total'] / $gatewayTotal) * 100 : 0; ?>
                        <div class="bar__row">
                            <div class="bar__meta">
                                <span><?= e(ucfirst((string) $row['gateway'])) ?> (<?= e((string) $row['c']) ?>)</span>
                                <span class="strong"><?= e(money((float) $row['total'])) ?></span>
                            </div>
                            <div class="bar__track"><div class="bar__fill" style="width:<?= e(number_format($share, 1)) ?>%"></div></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div style="display:grid;gap:1.25rem;grid-template-columns:minmax(0,1.4fr) minmax(0,1fr);align-items:start" class="cart-grid">
    <div>
        <div class="card">
            <div class="card__head"><h2>Server capacity</h2>
                <div class="grow"></div>
                <?php if (Auth::can('servers.view')): ?>
                    <a class="btn btn--ghost btn--sm" href="<?= e(url('/admin/servers')) ?>">Manage servers</a>
                <?php endif; ?>
            </div>
            <div class="card__body card__body--flush">
                <?php if ($servers === []): ?>
                    <div class="empty" style="padding:2rem">
                        <p class="mb-2">No servers configured. Provisioning needs at least one active CyberPanel server.</p>
                        <?php if (Auth::can('servers.manage')): ?>
                            <a class="btn" href="<?= e(url('/admin/servers/create')) ?>">Add your first server</a>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data stack">
                            <thead>
                            <tr><th>Server</th><th>Status</th><th>Accounts</th><th>Last check</th></tr>
                            </thead>
                            <tbody>
                            <?php foreach ($servers as $server): ?>
                                <tr>
                                    <td data-label="Server">
                                        <strong><?= e((string) $server['name']) ?></strong>
                                        <div class="tiny muted"><?= e((string) $server['hostname']) ?></div>
                                    </td>
                                    <td data-label="Status">
                                        <span class="badge badge--<?= e(status_badge((string) $server['status'])) ?>">
                                            <?= e(human_status((string) $server['status'])) ?>
                                        </span>
                                        <?php if ((string) $server['last_status'] !== 'unknown'): ?>
                                            <div class="tiny">
                                                <span class="dot dot--<?= (string) $server['last_status'] === 'online' ? 'success' : 'danger' ?>"></span>
                                                API <?= e((string) $server['last_status']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Accounts">
                                        <?= e((string) (int) $server['current_accounts']) ?>
                                        <?= (int) $server['max_accounts'] > 0 ? ' / ' . e((string) (int) $server['max_accounts']) : ' <span class="tiny muted">(unlimited)</span>' ?>
                                        <?php if ((int) $server['max_accounts'] > 0): ?>
                                            <?php $used = min(100, ((int) $server['current_accounts'] / max(1, (int) $server['max_accounts'])) * 100); ?>
                                            <div class="bar__track mt-1"><div class="bar__fill" style="width:<?= e(number_format($used, 1)) ?>%"></div></div>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Last check" class="small">
                                        <?= e(format_date((string) ($server['last_status_at'] ?? ''), true)) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($apiFailures !== []): ?>
            <div class="card">
                <div class="card__head">
                    <h2>Recent CyberPanel API failures</h2>
                    <div class="grow"></div>
                    <a class="btn btn--ghost btn--sm" href="<?= e(url('/admin/logs/api?result=failed')) ?>">All failures</a>
                </div>
                <div class="card__body card__body--flush">
                    <div class="table-wrap">
                        <table class="data stack">
                            <thead><tr><th>When</th><th>Server</th><th>Action</th><th>Error</th></tr></thead>
                            <tbody>
                            <?php foreach ($apiFailures as $log): ?>
                                <tr>
                                    <td data-label="When" class="small nowrap"><?= e(format_date((string) $log['created_at'], true)) ?></td>
                                    <td data-label="Server"><?= e((string) ($log['server_name'] ?? '—')) ?></td>
                                    <td data-label="Action" class="small"><code><?= e((string) $log['endpoint']) ?></code></td>
                                    <td data-label="Error" class="small"><?= e(substr((string) ($log['error'] ?? ''), 0, 160)) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <div>
        <div class="card">
            <div class="card__head"><h2>Automation health</h2></div>
            <div class="card__body">
                <?php if ($lastCron === []): ?>
                    <div class="alert alert--warning mb-0">
                        <strong>No cron run has been recorded.</strong>
                        Renewals, provisioning and email delivery all depend on cron. See DEPLOYMENT.md for the exact
                        commands to add.
                    </div>
                <?php else: ?>
                    <table class="kv">
                        <tbody>
                        <?php foreach ($lastCron as $run): ?>
                            <?php
                            $stale = strtotime((string) $run['started_at']) < strtotime('-2 days');
                            ?>
                            <tr>
                                <th>
                                    <?= e((string) $run['job']) ?>
                                    <div class="tiny muted"><?= e(format_date((string) $run['started_at'], true)) ?></div>
                                </th>
                                <td class="right">
                                    <span class="badge badge--<?= e(status_badge((string) $run['status'])) ?>">
                                        <?= e(human_status((string) $run['status'])) ?>
                                    </span>
                                    <?php if ($stale): ?>
                                        <div class="tiny" style="color:var(--warning)">Not run recently</div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php if (Auth::can('logs.view')): ?>
                        <a class="btn btn--ghost btn--sm btn--block mt-2" href="<?= e(url('/admin/logs/cron')) ?>">Cron history</a>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($activity !== []): ?>
            <div class="card">
                <div class="card__head">
                    <h2>Latest activity</h2>
                    <div class="grow"></div>
                    <a class="btn btn--ghost btn--sm" href="<?= e(url('/admin/logs')) ?>">Audit log</a>
                </div>
                <div class="card__body">
                    <ul class="timeline">
                        <?php foreach ($activity as $entry): ?>
                            <li>
                                <span class="timeline__time">
                                    <?= e(format_date((string) $entry['created_at'], true)) ?>
                                    &middot; <?= e((string) ($entry['user_name'] ?? 'System')) ?>
                                </span>
                                <span class="timeline__text"><?= e((string) $entry['description']) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<style>
    @media (max-width: 980px) { .cart-grid { grid-template-columns: 1fr !important; } }
</style>
