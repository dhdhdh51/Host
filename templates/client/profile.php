<?php
/**
 * @var array<string,mixed>|null $profile
 * @var array<string,string>     $countries
 */
$value = static function (string $key) use ($profile): string {
    $old = old($key, null);
    if ($old !== null && $old !== '') {
        return (string) $old;
    }

    return (string) ($profile[$key] ?? '');
};
?>
<div style="display:grid;gap:1.25rem;grid-template-columns:minmax(0,1.5fr) minmax(0,1fr);align-items:start" class="cart-grid">
    <div class="card">
        <div class="card__head"><h2>Your details</h2></div>
        <div class="card__body">
            <form method="post" action="<?= e(url('/client/profile')) ?>">
                <?= csrf_field() ?>

                <div class="form-grid">
                    <div class="field">
                        <label for="first_name">First name <span class="req">*</span></label>
                        <input id="first_name" name="first_name" type="text" maxlength="60" required
                               value="<?= e($value('first_name')) ?>">
                    </div>
                    <div class="field">
                        <label for="last_name">Last name <span class="req">*</span></label>
                        <input id="last_name" name="last_name" type="text" maxlength="60" required
                               value="<?= e($value('last_name')) ?>">
                    </div>
                    <div class="field">
                        <label for="email">Email address</label>
                        <input id="email" type="email" value="<?= e((string) ($profile['email'] ?? '')) ?>" readonly>
                        <div class="hint">
                            Changing your sign-in address needs re-verification -
                            <a href="<?= e(url('/client/tickets/new')) ?>">ask support</a> and we will handle it.
                        </div>
                    </div>
                    <div class="field">
                        <label for="phone">Phone <span class="req">*</span></label>
                        <input id="phone" name="phone" type="tel" maxlength="30" required value="<?= e($value('phone')) ?>">
                    </div>
                    <div class="field full">
                        <label for="company">Company name</label>
                        <input id="company" name="company" type="text" maxlength="150" value="<?= e($value('company')) ?>">
                    </div>
                </div>

                <fieldset>
                    <legend>Billing address</legend>
                    <div class="form-grid">
                        <div class="field full">
                            <label for="address1">Address line 1 <span class="req">*</span></label>
                            <input id="address1" name="address1" type="text" maxlength="190" required value="<?= e($value('address1')) ?>">
                        </div>
                        <div class="field full">
                            <label for="address2">Address line 2</label>
                            <input id="address2" name="address2" type="text" maxlength="190" value="<?= e($value('address2')) ?>">
                        </div>
                        <div class="field">
                            <label for="city">City <span class="req">*</span></label>
                            <input id="city" name="city" type="text" maxlength="90" required value="<?= e($value('city')) ?>">
                        </div>
                        <div class="field">
                            <label for="state">State / region <span class="req">*</span></label>
                            <input id="state" name="state" type="text" maxlength="90" required value="<?= e($value('state')) ?>">
                        </div>
                        <div class="field">
                            <label for="postcode">ZIP / postal code <span class="req">*</span></label>
                            <input id="postcode" name="postcode" type="text" maxlength="20" required value="<?= e($value('postcode')) ?>">
                        </div>
                        <div class="field">
                            <label for="country">Country <span class="req">*</span></label>
                            <select id="country" name="country" required>
                                <option value="">Choose a country</option>
                                <?php foreach ($countries as $code => $name): ?>
                                    <option value="<?= e($code) ?>" <?= strtoupper($value('country')) === $code ? 'selected' : '' ?>>
                                        <?= e($name) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="hint">Used to calculate tax on your invoices.</div>
                        </div>
                        <div class="field full">
                            <label for="tax_id">Tax / GST number</label>
                            <input id="tax_id" name="tax_id" type="text" maxlength="60" value="<?= e($value('tax_id')) ?>">
                            <div class="hint">Printed on your invoices when provided.</div>
                        </div>
                    </div>
                </fieldset>

                <button class="btn" type="submit">Save details</button>
            </form>
        </div>
    </div>

    <div>
        <div class="card">
            <div class="card__head"><h3>Change password</h3></div>
            <div class="card__body">
                <form method="post" action="<?= e(url('/client/profile/password')) ?>">
                    <?= csrf_field() ?>
                    <div class="field">
                        <label for="current_password">Current password <span class="req">*</span></label>
                        <input id="current_password" name="current_password" type="password" autocomplete="current-password" required>
                    </div>
                    <div class="field">
                        <label for="password">New password <span class="req">*</span></label>
                        <input id="password" name="password" type="password" autocomplete="new-password" required>
                        <div class="hint">At least 10 characters with upper case, lower case, a number and a symbol.</div>
                    </div>
                    <div class="field">
                        <label for="password_confirmation">Confirm new password <span class="req">*</span></label>
                        <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
                    </div>
                    <button class="btn btn--block" type="submit">Update password</button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card__head"><h3>Account</h3></div>
            <div class="card__body">
                <table class="kv">
                    <tbody>
                    <tr>
                        <th>Status</th>
                        <td>
                            <span class="badge badge--<?= e(status_badge((string) ($profile['status'] ?? ''))) ?>">
                                <?= e(human_status((string) ($profile['status'] ?? ''))) ?>
                            </span>
                        </td>
                    </tr>
                    <tr>
                        <th>Email verified</th>
                        <td>
                            <?= ($profile['email_verified_at'] ?? null) !== null
                                ? '<span class="badge badge--success">Verified</span>'
                                : '<span class="badge badge--warning">Not verified</span>' ?>
                        </td>
                    </tr>
                    <tr><th>Customer since</th><td><?= e(format_date((string) ($profile['created_at'] ?? ''))) ?></td></tr>
                    <tr><th>Last sign-in</th><td><?= e(format_date((string) ($profile['last_login_at'] ?? ''), true)) ?></td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<style>
    @media (max-width: 980px) { .cart-grid { grid-template-columns: 1fr !important; } }
</style>
