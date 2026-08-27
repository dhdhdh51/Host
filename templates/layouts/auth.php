<?php
/**
 * Sign-in / registration layout.
 *
 * @var string                            $content
 * @var string|null                       $metaTitle
 * @var string                            $brandName
 * @var string                            $brandLogo
 * @var list<array{type:string,message:string}> $flash
 */
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e(($metaTitle ?? 'Sign in') . ' - ' . $brandName) ?></title>
    <?php if (($brandFavicon = (string) setting('branding.favicon', '')) !== ''): ?>
        <link rel="icon" href="<?= e($brandFavicon) ?>">
    <?php endif; ?>
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body>
<div class="auth">
    <div class="auth__card <?= isset($wide) && $wide ? 'auth-wide' : '' ?>">
        <div class="auth__brand">
            <?php if ($brandLogo !== ''): ?>
                <a href="<?= e(url('/')) ?>"><img src="<?= e($brandLogo) ?>" alt="<?= e($brandName) ?>" style="max-height:44px"></a>
            <?php else: ?>
                <div class="sidebar__mark"><?= e(strtoupper(substr($brandName, 0, 1))) ?></div>
            <?php endif; ?>
            <h1><?= e($brandName) ?></h1>
            <p><?= e($metaTitle ?? 'Client area') ?></p>
        </div>

        <div class="auth__panel">
            <?= view('partials/flash', ['flash' => $flash]) ?>
            <?= $content ?>
        </div>

        <div class="auth__foot">
            <a href="<?= e(url('/')) ?>">&larr; Back to <?= e($brandName) ?></a>
        </div>
    </div>
</div>
<div class="toasts"></div>
<script>window.HostFlow = { csrf: <?= json_encode(csrf_token()) ?> };</script>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
