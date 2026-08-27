<?php
/** @var string $message */
?>
<div class="auth__panel center">
    <div class="empty__icon" style="margin:0 auto 1rem">&#9888;</div>
    <h1 style="font-size:2.4rem;margin-bottom:.25rem">500</h1>
    <h2 style="font-size:1.05rem">Something went wrong on our side</h2>
    <p class="muted"><?= e($message) ?></p>
    <p class="small muted">The details were written to the server log. If you were completing a payment, do not pay again -
        contact support and we will confirm its status.</p>
    <a class="btn" href="<?= e(url('/')) ?>">Homepage</a>
</div>
