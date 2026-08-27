<?php
/** @var string $message */
?>
<div class="auth__panel center">
    <div class="empty__icon" style="margin:0 auto 1rem">?</div>
    <h1 style="font-size:2.4rem;margin-bottom:.25rem">404</h1>
    <h2 style="font-size:1.05rem">We could not find that page</h2>
    <p class="muted"><?= e($message) ?></p>
    <div class="btn-row" style="justify-content:center">
        <a class="btn" href="<?= e(url('/')) ?>">Homepage</a>
        <a class="btn btn--ghost" href="<?= e(url('/hosting')) ?>">Browse hosting</a>
    </div>
</div>
