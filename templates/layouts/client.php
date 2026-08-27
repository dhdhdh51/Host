<?php
/**
 * Customer panel layout.
 *
 * @var string                $content
 * @var array<string,mixed>|null $authUser
 * @var string                $authName
 * @var string                $brandName
 * @var string                $brandLogo
 * @var string                $currentPath
 * @var list<array{type:string,message:string}> $flash
 */
$userId       = (int) ($authUser['id'] ?? 0);
$unread       = $userId > 0 ? (new App\Repositories\NotificationRepository())->unreadCount($userId) : 0;
$notifications = $userId > 0 ? (new App\Repositories\NotificationRepository())->latestForUser($userId, 6) : [];
$cartCount    = (new App\Services\CartService())->count();

$nav = [
    ['Overview', '/client', 'H'],
    ['My services', '/client/services', 'S'],
    ['Domains', '/client/domains', 'D'],
    ['Invoices', '/client/invoices', 'I'],
    ['Orders', '/client/orders', 'O'],
    ['Support', '/client/tickets', 'T'],
];

$isActive = static function (string $path) use ($currentPath): bool {
    return $currentPath === $path || ($path !== '/client' && str_starts_with($currentPath, $path));
};
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e(($metaTitle ?? 'Client area') . ' - ' . $brandName) ?></title>
    <?php if (($favicon = (string) setting('branding.favicon', '')) !== ''): ?>
        <link rel="icon" href="<?= e($favicon) ?>">
    <?php endif; ?>
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body>
<div class="shell">
    <aside class="sidebar">
        <a class="sidebar__brand" href="<?= e(url('/client')) ?>">
            <?php if ($brandLogo !== ''): ?>
                <img src="<?= e($brandLogo) ?>" alt="<?= e($brandName) ?>">
            <?php else: ?>
                <span class="sidebar__mark"><?= e(strtoupper(substr($brandName, 0, 1))) ?></span>
            <?php endif; ?>
            <span>
                <span class="sidebar__title"><?= e($brandName) ?></span>
                <span class="sidebar__sub">Client area</span>
            </span>
        </a>

        <nav class="sidebar__nav">
            <?php foreach ($nav as [$label, $path, $icon]): ?>
                <a class="sidebar__link <?= $isActive($path) ? 'is-active' : '' ?>" href="<?= e(url($path)) ?>">
                    <span class="ico"><?= e($icon) ?></span><?= e($label) ?>
                </a>
            <?php endforeach; ?>

            <div class="sidebar__group">Account</div>
            <a class="sidebar__link <?= $isActive('/client/profile') ? 'is-active' : '' ?>" href="<?= e(url('/client/profile')) ?>">
                <span class="ico">P</span>My profile
            </a>
            <a class="sidebar__link <?= $isActive('/client/notifications') ? 'is-active' : '' ?>" href="<?= e(url('/client/notifications')) ?>">
                <span class="ico">N</span>Notifications
                <?php if ($unread > 0): ?><span class="count"><?= e((string) $unread) ?></span><?php endif; ?>
            </a>

            <div class="sidebar__group">Shop</div>
            <a class="sidebar__link" href="<?= e(url('/hosting')) ?>"><span class="ico">+</span>Order hosting</a>
            <a class="sidebar__link" href="<?= e(url('/cart')) ?>">
                <span class="ico">C</span>Cart
                <?php if ($cartCount > 0): ?><span class="count"><?= e((string) $cartCount) ?></span><?php endif; ?>
            </a>
        </nav>

        <div style="padding:1rem 1.15rem;border-top:1px solid rgba(148,163,184,.14)">
            <div class="tiny" style="color:#94a3b8">Signed in as</div>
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
                <h1><?= e($metaTitle ?? 'Client area') ?></h1>
            </div>
            <div class="topbar__spacer"></div>
            <?php if ($notifications !== []): ?>
                <a class="btn btn--ghost btn--sm" href="<?= e(url('/client/notifications')) ?>">
                    Notifications<?= $unread > 0 ? ' (' . e((string) $unread) . ')' : '' ?>
                </a>
            <?php endif; ?>
            <a class="btn btn--sm" href="<?= e(url('/hosting')) ?>">Order hosting</a>
        </header>

        <div class="content">
            <?= view('partials/flash', ['flash' => $flash]) ?>

            <?php if (($notice = (string) setting('general.client_panel_notice', '')) !== ''): ?>
                <div class="notice-bar"><?= e($notice) ?></div>
            <?php endif; ?>

            <?= $content ?>
        </div>
    </div>
</div>

<div class="toasts"></div>
<script>window.HostFlow = { csrf: <?= json_encode(csrf_token()) ?> };</script>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
