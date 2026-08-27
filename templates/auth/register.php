<?php
/**
 * @var array<string,string> $countries
 * @var bool                 $termsRequired
 */
$field = static function (string $name): string {
    return error_for($name) !== null ? 'has-error' : '';
};
?>
<h2 style="font-size:1.15rem;margin-bottom:.3rem">Create your account</h2>
<p class="small muted mb-2">
    We need your billing address so invoices and tax are calculated correctly.
</p>

<form method="post" action="<?= e(url('/register')) ?>" autocomplete="on">
    <?= csrf_field() ?>

    <div class="form-grid">
        <div class="field <?= $field('first_name') ?>">
            <label for="first_name">First name <span class="req">*</span></label>
            <input id="first_name" name="first_name" type="text" maxlength="60" required autofocus
                   autocomplete="given-name" value="<?= e((string) old('first_name')) ?>">
            <?php if (error_for('first_name') !== null): ?><div class="error-text"><?= e((string) error_for('first_name')) ?></div><?php endif; ?>
        </div>

        <div class="field <?= $field('last_name') ?>">
            <label for="last_name">Last name <span class="req">*</span></label>
            <input id="last_name" name="last_name" type="text" maxlength="60" required
                   autocomplete="family-name" value="<?= e((string) old('last_name')) ?>">
            <?php if (error_for('last_name') !== null): ?><div class="error-text"><?= e((string) error_for('last_name')) ?></div><?php endif; ?>
        </div>

        <div class="field <?= $field('email') ?>">
            <label for="email">Email address <span class="req">*</span></label>
            <input id="email" name="email" type="email" maxlength="190" required
                   autocomplete="email" value="<?= e((string) old('email')) ?>">
            <div class="hint">Used to sign in and to receive invoices.</div>
            <?php if (error_for('email') !== null): ?><div class="error-text"><?= e((string) error_for('email')) ?></div><?php endif; ?>
        </div>

        <div class="field <?= $field('phone') ?>">
            <label for="phone">Phone <span class="req">*</span></label>
            <input id="phone" name="phone" type="tel" maxlength="30" required
                   autocomplete="tel" value="<?= e((string) old('phone')) ?>">
            <?php if (error_for('phone') !== null): ?><div class="error-text"><?= e((string) error_for('phone')) ?></div><?php endif; ?>
        </div>

        <div class="field full">
            <label for="company">Company name</label>
            <input id="company" name="company" type="text" maxlength="150"
                   autocomplete="organization" value="<?= e((string) old('company')) ?>">
            <div class="hint">Optional. Printed on your invoices when provided.</div>
        </div>

        <div class="field <?= $field('password') ?>">
            <label for="password">Password <span class="req">*</span></label>
            <input id="password" name="password" type="password" autocomplete="new-password" required>
            <div class="hint">At least 10 characters with upper case, lower case, a number and a symbol.</div>
            <?php if (error_for('password') !== null): ?><div class="error-text"><?= e((string) error_for('password')) ?></div><?php endif; ?>
        </div>

        <div class="field <?= $field('password_confirmation') ?>">
            <label for="password_confirmation">Confirm password <span class="req">*</span></label>
            <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
            <?php if (error_for('password_confirmation') !== null): ?><div class="error-text"><?= e((string) error_for('password_confirmation')) ?></div><?php endif; ?>
        </div>
    </div>

    <fieldset class="mt-2">
        <legend>Billing address</legend>
        <div class="form-grid">
            <div class="field full <?= $field('address1') ?>">
                <label for="address1">Address <span class="req">*</span></label>
                <input id="address1" name="address1" type="text" maxlength="190" required
                       autocomplete="address-line1" value="<?= e((string) old('address1')) ?>">
                <?php if (error_for('address1') !== null): ?><div class="error-text"><?= e((string) error_for('address1')) ?></div><?php endif; ?>
            </div>

            <div class="field <?= $field('city') ?>">
                <label for="city">City <span class="req">*</span></label>
                <input id="city" name="city" type="text" maxlength="90" required
                       autocomplete="address-level2" value="<?= e((string) old('city')) ?>">
            </div>

            <div class="field <?= $field('state') ?>">
                <label for="state">State / region <span class="req">*</span></label>
                <input id="state" name="state" type="text" maxlength="90" required
                       autocomplete="address-level1" value="<?= e((string) old('state')) ?>">
            </div>

            <div class="field <?= $field('postcode') ?>">
                <label for="postcode">ZIP / postal code <span class="req">*</span></label>
                <input id="postcode" name="postcode" type="text" maxlength="20" required
                       autocomplete="postal-code" value="<?= e((string) old('postcode')) ?>">
            </div>

            <div class="field <?= $field('country') ?>">
                <label for="country">Country <span class="req">*</span></label>
                <select id="country" name="country" required autocomplete="country">
                    <option value="">Choose a country</option>
                    <?php foreach ($countries as $code => $name): ?>
                        <option value="<?= e($code) ?>" <?= (string) old('country') === $code ? 'selected' : '' ?>>
                            <?= e($name) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="hint">Determines the tax applied to your invoices.</div>
            </div>
        </div>
    </fieldset>

    <?php if ($termsRequired): ?>
        <div class="check mb-2">
            <input id="accept_terms" name="accept_terms" type="checkbox" value="1" required>
            <label for="accept_terms">
                I agree to the <a href="<?= e(url('/terms')) ?>" target="_blank" rel="noopener">Terms of Service</a>,
                <a href="<?= e(url('/privacy')) ?>" target="_blank" rel="noopener">Privacy Policy</a> and
                <a href="<?= e(url('/refund-policy')) ?>" target="_blank" rel="noopener">Refund Policy</a>.
            </label>
        </div>
    <?php endif; ?>

    <button class="btn btn--block" type="submit">Create my account</button>
</form>

<p class="small center mt-2">Already have an account? <a href="<?= e(url('/login')) ?>">Sign in</a></p>
