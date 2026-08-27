<?php
/**
 * Public marketing site layout.
 *
 * @var string      $content
 * @var string|null $metaTitle
 * @var string|null $metaDescription
 * @var string      $brandName
 * @var string      $brandLogo
 * @var list<array{type:string,message:string}> $flash
 */
$cartCount   = (new App\Services\CartService())->count();
$signedIn    = App\Core\Auth::check();
$isStaff     = App\Core\Auth::isStaff();
$socialImage = (string) setting('branding.social_image', '');
$description = $metaDescription ?? (string) setting('branding.meta_description', '');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(($metaTitle ?? '') !== '' ? $metaTitle . ' - ' . $brandName : $brandName) ?></title>
    <meta name="description" content="<?= e($description) ?>">
    <link rel="canonical" href="<?= e(url($currentPath ?? '/')) ?>">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="<?= e($brandName) ?>">
    <meta property="og:title" content="<?= e($metaTitle ?? $brandName) ?>">
    <meta property="og:description" content="<?= e($description) ?>">
    <meta property="og:url" content="<?= e(url($currentPath ?? '/')) ?>">
    <?php if ($socialImage !== ''): ?>
        <meta property="og:image" content="<?= e($socialImage) ?>">
        <meta name="twitter:card" content="summary_large_image">
    <?php endif; ?>
    <?php if (($favicon = (string) setting('branding.favicon', '')) !== ''): ?>
        <link rel="icon" href="<?= e($favicon) ?>">
    <?php endif; ?>
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body>
<header class="site-header">
    <div class="site-header__inner">
        <a class="site-logo" href="<?= e(url('/')) ?>">
            <?php if ($brandLogo !== ''): ?>
                <img src="<?= e($brandLogo) ?>" alt="<?= e($brandName) ?>" style="max-height:32px">
            <?php else: ?>
                <span class="sidebar__mark"><?= e(strtoupper(substr($brandName, 0, 1))) ?></span>
            <?php endif; ?>
            <span><?= e($brandName) ?></span>
        </a>

        <button class="site-burger" type="button" data-nav-toggle aria-label="Toggle navigation">&#9776;</button>

        <nav class="site-nav">
            <a href="<?= e(url('/hosting')) ?>">Hosting</a>
            <a href="<?= e(url('/features')) ?>">Features</a>
            <a href="<?= e(url('/contact')) ?>">Contact</a>
            <a href="<?= e(url('/cart')) ?>">
                Cart<?= $cartCount > 0 ? ' (' . e((string) $cartCount) . ')' : '' ?>
            </a>
            <?php if ($signedIn): ?>
                <a class="btn btn--sm" href="<?= e(url($isStaff ? '/admin' : '/client')) ?>">
                    <?= $isStaff ? 'Admin panel' : 'My account' ?>
                </a>
            <?php else: ?>
                <a class="btn btn--ghost btn--sm" href="<?= e(url('/login')) ?>">Sign in</a>
                <?php if ((bool) setting('general.registration_enabled', true)): ?>
                    <a class="btn btn--sm" href="<?= e(url('/register')) ?>">Get started</a>
                <?php endif; ?>
            <?php endif; ?>
        </nav>
    </div>
</header>

<?php if (($flash ?? []) !== [] || errors() !== []): ?>
    <div class="section" style="padding:1.25rem">
        <div class="section__inner" style="max-width:760px">
            <?= view('partials/flash', ['flash' => $flash ?? []]) ?>
        </div>
    </div>
<?php endif; ?>

<main>
    <?= $content ?>
</main>

<footer class="site-footer">
    <div class="site-footer__inner">
        <div>
            <h4><?= e($brandName) ?></h4>
            <p style="margin:0 0 .6rem"><?= e((string) setting('branding.meta_description', '')) ?></p>
            <?php if (($supportEmail = (string) setting('branding.support_email', '')) !== ''): ?>
                <a href="mailto:<?= e($supportEmail) ?>"><?= e($supportEmail) ?></a>
            <?php endif; ?>
            <?php if (($supportPhone = (string) setting('branding.support_phone', '')) !== ''): ?>
                <span><?= e($supportPhone) ?></span>
            <?php endif; ?>
        </div>
        <div>
            <h4>Hosting</h4>
            <a href="<?= e(url('/hosting')) ?>">All plans</a>
            <a href="<?= e(url('/features')) ?>">Features</a>
            <a href="<?= e(url('/cart')) ?>">Your cart</a>
        </div>
        <div>
            <h4>Company</h4>
            <a href="<?= e(url('/about')) ?>">About</a>
            <a href="<?= e(url('/contact')) ?>">Contact</a>
        </div>
        <div>
            <h4>Legal</h4>
            <a href="<?= e(url('/terms')) ?>">Terms of Service</a>
            <a href="<?= e(url('/privacy')) ?>">Privacy Policy</a>
            <a href="<?= e(url('/refund-policy')) ?>">Refund Policy</a>
        </div>
    </div>
    <div class="site-footer__bar">
        <span>&copy; <?= e(date('Y')) ?> <?= e((string) setting('branding.company_name', $brandName)) ?>. All rights reserved.</span>
        <span><?= e((string) setting('branding.footer_text', 'Hosting powered by CyberPanel and OpenLiteSpeed.')) ?></span>
    </div>
</footer>

<div class="toasts"></div>
<script>window.HostFlow = { csrf: <?= json_encode(csrf_token()) ?> };</script>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
