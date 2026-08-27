<?php
/** @var string $message */
?>
<div class="auth__panel center">
    <div class="empty__icon" style="margin:0 auto 1rem">&#128274;</div>
    <h1 style="font-size:2.4rem;margin-bottom:.25rem">403</h1>
    <h2 style="font-size:1.05rem">You do not have access to that</h2>
    <p class="muted"><?= e($message) ?></p>
    <p class="small muted">If you believe this is a mistake, ask a super administrator to review your role permissions.</p>
    <a class="btn" href="<?= e(url('/')) ?>">Back to safety</a>
</div>
