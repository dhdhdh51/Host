<h2 style="font-size:1.15rem;margin-bottom:.3rem">Reset your password</h2>
<p class="small muted mb-2">
    Enter the email address on your account and we will send a single-use link. For your security we do not reveal
    whether an address is registered.
</p>

<form method="post" action="<?= e(url('/forgot-password')) ?>">
    <?= csrf_field() ?>
    <div class="field">
        <label for="email">Email address</label>
        <input id="email" name="email" type="email" autocomplete="username" required autofocus
               value="<?= e((string) old('email')) ?>">
    </div>
    <button class="btn btn--block" type="submit">Email me a reset link</button>
</form>

<p class="small center mt-2"><a href="<?= e(url('/login')) ?>">Back to sign in</a></p>
