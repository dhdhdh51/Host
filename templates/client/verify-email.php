<?php /** @var string $email */ ?>
<h2 style="font-size:1.15rem;margin-bottom:.3rem">Confirm your email address</h2>
<p class="small muted mb-2">
    We sent a verification link to <strong><?= e($email) ?></strong>. Click it to unlock ordering, invoices and support.
    Check your spam folder if it has not arrived within a few minutes.
</p>

<form method="post" action="<?= e(url('/client/verify-email/resend')) ?>">
    <?= csrf_field() ?>
    <button class="btn btn--block" type="submit">Send the link again</button>
</form>

<form method="post" action="<?= e(url('/logout')) ?>" class="mt-1">
    <?= csrf_field() ?>
    <button class="btn btn--ghost btn--block" type="submit">Sign out</button>
</form>
