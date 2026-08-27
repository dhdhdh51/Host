<?php
/**
 * Minimal layout: error pages, maintenance notice, gateway hand-off.
 *
 * @var string      $content
 * @var string|null $metaTitle
 * @var string      $brandName
 */
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e(($metaTitle ?? 'Notice') . ' - ' . ($brandName ?? 'HostFlow')) ?></title>
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body>
<div class="auth">
    <div class="auth__card">
        <?= $content ?>
    </div>
</div>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
