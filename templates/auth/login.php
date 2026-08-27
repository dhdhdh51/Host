<?php /** @var string $intended */ ?>
<h2 style="font-size:1.15rem;margin-bottom:.3rem">Sign in</h2>
<p class="small muted mb-2">Manage your hosting, invoices and support tickets.</p>

<form method="post" action="<?= e(url('/login')) ?>">
    <?= csrf_field() ?>
    <div class="field <?= error_for('email') !== null ? 'has-error' : '' ?>">
        <label for="email">Email address</label>
        <input id="email" name="email" type="email" autocomplete="username" required autofocus
               value="<?= e((string) old('email')) ?>">
        <?php if (error_for('email') !== null): ?>
            <div class="error-text"><?= e((string) error_for('email')) ?></div>
        <?php endif; ?>
    </div>

    <div class="field">
        <label for="password">Password</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required>
    </div>

    <button class="btn btn--block" type="submit">Sign in</button>
</form>

<div class="flex-between mt-2 small">
    <a href="<?= e(url('/forgot-password')) ?>">Forgot your password?</a>
    <?php if ((bool) setting('general.registration_enabled', true)): ?>
        <a href="<?= e(url('/register')) ?>">Create an account</a>
    <?php endif; ?>
</div>
