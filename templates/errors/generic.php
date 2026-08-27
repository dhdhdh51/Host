<?php
/**
 * @var int    $status
 * @var string $message
 */
?>
<div class="auth__panel center">
    <div class="empty__icon" style="margin:0 auto 1rem">!</div>
    <h1 style="font-size:2.4rem;margin-bottom:.25rem"><?= e((string) $status) ?></h1>
    <p class="muted"><?= e($message) ?></p>
    <div class="btn-row" style="justify-content:center">
        <a class="btn" href="<?= e(url('/')) ?>">Go to the homepage</a>
        <a class="btn btn--ghost" href="<?= e(url('/login')) ?>">Sign in</a>
    </div>
</div>
