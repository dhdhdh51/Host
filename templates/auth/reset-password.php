<?php
/**
 * @var string $token
 * @var bool   $valid
 * @var string $reason
 */
?>
<h2 style="font-size:1.15rem;margin-bottom:.3rem">Choose a new password</h2>

<?php if (!$valid): ?>
    <div class="alert alert--error"><?= e($reason) ?></div>
    <a class="btn btn--block" href="<?= e(url('/forgot-password')) ?>">Request a new link</a>
<?php else: ?>
    <p class="small muted mb-2">
        Pick something long and unique. Minimum 10 characters with upper case, lower case, a number and a symbol.
    </p>
    <form method="post" action="<?= e(url('/reset-password')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="token" value="<?= e($token) ?>">

        <div class="field <?= error_for('password') !== null ? 'has-error' : '' ?>">
            <label for="password">New password</label>
            <input id="password" name="password" type="password" autocomplete="new-password" required autofocus>
            <?php if (error_for('password') !== null): ?>
                <div class="error-text"><?= e((string) error_for('password')) ?></div>
            <?php endif; ?>
        </div>

        <div class="field <?= error_for('password_confirmation') !== null ? 'has-error' : '' ?>">
            <label for="password_confirmation">Confirm new password</label>
            <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
            <?php if (error_for('password_confirmation') !== null): ?>
                <div class="error-text"><?= e((string) error_for('password_confirmation')) ?></div>
            <?php endif; ?>
        </div>

        <button class="btn btn--block" type="submit">Update password</button>
    </form>
<?php endif; ?>
