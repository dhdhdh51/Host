<?php
/**
 * Admin panel layout. Navigation entries are filtered by permission, so a staff
 * member never sees a link they cannot open.
 *
 * @var string                $content
 * @var array<string,mixed>|null $authUser
 * @var string                $authName
 * @var string                $brandName
 * @var string                $brandLogo
 * @var string                $currentPath
 * @var list<array{type:string,message:string}> $flash
 */

use App\Core\Auth;

$counts = [];
try {
    $db = App\Core\Database::instance();
    $counts = [
        'tickets'      => (int) $db->scalar('SELECT COUNT(*) FROM tickets WHERE status IN ("open","customer_reply")'),
        'orders'       => (int) $db->scalar('SELECT COUNT(*) FROM orders WHERE status IN ("pending","awaiting_payment","fraud_review")'),
        'provisioning' => (int) $db->scalar('SELECT COUNT(*) FROM provisioning_jobs WHERE status IN ("failed","retrying")'),
        'invoices'     => (int) $db->scalar('SELECT COUNT(*) FROM invoices WHERE status = "overdue"'),
    ];
} catch (Throwable $e) {
    $counts = ['tickets' => 0, 'orders' => 0, 'provisioning' => 0, 'invoices' => 0];
}

/**
 * [label, path, icon, permission|null, badge count key|null, danger badge?]
 */
$sections = [
    'Overview' => [
        ['Dashboard', '/admin', 'D', null, null, false],
    ],
    'Billing' => [
        ['Orders', '/admin/orders', 'O', 'orders.view', 'orders', false],
        ['Invoices', '/admin/invoices', 'I', 'invoices.view', 'invoices', true],
        ['Payments', '/admin/payments', 'P', 'payments.view', null, false],
        ['Coupons', '/admin/coupons', '%', 'coupons.manage', null, false],
        ['Tax rules', '/admin/taxes', 'T', 'taxes.manage', null, false],
    ],
    'Hosting' => [
        ['Services', '/admin/services', 'S', 'services.view', null, false],
        ['Provisioning', '/admin/provisioning', 'Q', 'provisioning.manage', 'provisioning', true],
        ['Servers', '/admin/servers', 'V', 'servers.view', null, false],
        ['Products', '/admin/products', 'B', 'products.view', null, false],
        ['Categories', '/admin/categories', 'C', 'products.view', null, false],
        ['Domains', '/admin/domains', 'W', 'domains.view', null, false],
    ],
    'Customers' => [
        ['Customers', '/admin/customers', 'U', 'customers.view', null, false],
        ['Tickets', '/admin/tickets', 'H', 'tickets.view', 'tickets', false],
        ['Departments', '/admin/departments', 'E', 'tickets.reply', null, false],
    ],
    'Insight' => [
        ['Reports', '/admin/reports', 'R', 'reports.view', null, false],
        ['Audit log', '/admin/logs', 'L', 'logs.view', null, false],
        ['API logs', '/admin/logs/api', 'A', 'logs.view', null, false],
        ['Webhooks', '/admin/logs/webhooks', 'K', 'logs.view', null, false],
        ['Cron history', '/admin/logs/cron', 'X', 'logs.view', null, false],
    ],
    'Configuration' => [
        ['Email templates', '/admin/emails', 'M', 'emails.manage', null, false],
        ['Settings', '/admin/settings', 'G', 'settings.manage', null, false],
        ['Staff & roles', '/admin/staff', 'Y', 'staff.manage', null, false],
        ['Backups', '/admin/backups', 'Z', 'backups.manage', null, false],
    ],
];

$isActive = static function (string $path) use ($currentPath): bool {
    if ($path === '/admin') {
        return $currentPath === '/admin';
    }

    return $currentPath === $path || str_starts_with($currentPath, $path . '/');
};

$maintenanceOn = (bool) setting('maintenance.enabled', false);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e(($metaTitle ?? 'Admin') . ' - ' . $brandName) ?></title>
    <?php if (($favicon = (string) setting('branding.favicon', '')) !== ''): ?>
        <link rel="icon" href="<?= e($favicon) ?>">
    <?php endif; ?>
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body>
<div class="shell">
    <aside class="sidebar">
        <a class="sidebar__brand" href="<?= e(url('/admin')) ?>">
            <?php if ($brandLogo !== ''): ?>
                <img src="<?= e($brandLogo) ?>" alt="<?= e($brandName) ?>">
            <?php else: ?>
                <span class="sidebar__mark"><?= e(strtoupper(substr($brandName, 0, 1))) ?></span>
            <?php endif; ?>
            <span>
                <span class="sidebar__title"><?= e($brandName) ?></span>
                <span class="sidebar__sub">Administration</span>
            </span>
        </a>

        <nav class="sidebar__nav">
            <?php foreach ($sections as $section => $links): ?>
                <?php
                $visible = array_values(array_filter(
                    $links,
                    static fn (array $link): bool => $link[3] === null || Auth::can($link[3])
                ));
                if ($visible === []) {
                    continue;
                }
                ?>
                <div class="sidebar__group"><?= e($section) ?></div>
                <?php foreach ($visible as [$label, $path, $icon, $permission, $countKey, $danger]): ?>
                    <a class="sidebar__link <?= $isActive($path) ? 'is-active' : '' ?>" href="<?= e(url($path)) ?>">
                        <span class="ico"><?= e($icon) ?></span><?= e($label) ?>
                        <?php if ($countKey !== null && ($counts[$countKey] ?? 0) > 0): ?>
                            <span class="count <?= $danger ? 'count--danger' : '' ?>"><?= e((string) $counts[$countKey]) ?></span>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </nav>

        <div style="padding:1rem 1.15rem;border-top:1px solid rgba(148,163,184,.14)">
            <div class="tiny" style="color:#94a3b8"><?= e((string) ($authUser['role_name'] ?? 'Staff')) ?></div>
            <div class="small" style="color:#e2e8f0;font-weight:600"><?= e($authName) ?></div>
            <form method="post" action="<?= e(url('/logout')) ?>" style="margin-top:.6rem">
                <?= csrf_field() ?>
                <button class="btn btn--ghost btn--sm btn--block" type="submit">Sign out</button>
            </form>
        </div>
    </aside>

    <div class="backdrop"></div>

    <div class="main">
        <header class="topbar">
            <button class="topbar__burger" type="button" data-sidebar-toggle aria-label="Toggle menu">&#9776;</button>
            <div>
                <h1><?= e($metaTitle ?? 'Admin') ?></h1>
                <div class="topbar__meta">All times UTC</div>
            </div>
            <div class="topbar__spacer"></div>
            <?php if ($maintenanceOn): ?>
                <span class="badge badge--warning">Maintenance mode on</span>
            <?php endif; ?>
            <a class="btn btn--ghost btn--sm" href="<?= e(url('/')) ?>" target="_blank" rel="noopener">View site</a>
        </header>

        <div class="content">
            <?= view('partials/flash', ['flash' => $flash]) ?>
            <?= $content ?>
        </div>
    </div>
</div>

<div class="toasts"></div>
<script>window.HostFlow = { csrf: <?= json_encode(csrf_token()) ?> };</script>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
