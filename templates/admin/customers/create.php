<p class="small"><a href="<?= e(url('/admin/customers')) ?>">&larr; All customers</a></p>

<div class="card" style="max-width:820px">
    <div class="card__head"><h2>Add a customer</h2></div>
    <div class="card__body">
        <p class="small muted">
            Accounts created here are marked active and verified. The customer can sign in immediately with the password
            you set - share it over a secure channel and ask them to change it.
        </p>
        <form method="post" action="<?= e(url('/admin/customers')) ?>">
            <?= csrf_field() ?>
            <div class="form-grid">
                <div class="field">
                    <label for="first_name">First name <span class="req">*</span></label>
                    <input id="first_name" name="first_name" type="text" maxlength="60" required value="<?= e((string) old('first_name')) ?>">
                </div>
                <div class="field">
                    <label for="last_name">Last name <span class="req">*</span></label>
                    <input id="last_name" name="last_name" type="text" maxlength="60" required value="<?= e((string) old('last_name')) ?>">
                </div>
                <div class="field">
                    <label for="email">Email <span class="req">*</span></label>
                    <input id="email" name="email" type="email" maxlength="190" required value="<?= e((string) old('email')) ?>">
                </div>
                <div class="field">
                    <label for="phone">Phone</label>
                    <input id="phone" name="phone" type="tel" maxlength="30" value="<?= e((string) old('phone')) ?>">
                </div>
                <div class="field">
                    <label for="company">Company</label>
                    <input id="company" name="company" type="text" maxlength="150" value="<?= e((string) old('company')) ?>">
                </div>
                <div class="field">
                    <label for="password">Password <span class="req">*</span></label>
                    <input id="password" name="password" type="password" autocomplete="new-password" required>
                    <div class="hint">Minimum 10 characters with upper case, lower case, a number and a symbol.</div>
                </div>
                <div class="field full">
                    <label for="address1">Address</label>
                    <input id="address1" name="address1" type="text" maxlength="190" value="<?= e((string) old('address1')) ?>">
                </div>
                <div class="field">
                    <label for="city">City</label>
                    <input id="city" name="city" type="text" maxlength="90" value="<?= e((string) old('city')) ?>">
                </div>
                <div class="field">
                    <label for="state">State / region</label>
                    <input id="state" name="state" type="text" maxlength="90" value="<?= e((string) old('state')) ?>">
                </div>
                <div class="field">
                    <label for="postcode">ZIP / postal code</label>
                    <input id="postcode" name="postcode" type="text" maxlength="20" value="<?= e((string) old('postcode')) ?>">
                </div>
                <div class="field">
                    <label for="country">Country code</label>
                    <input id="country" name="country" type="text" maxlength="2" placeholder="IN" value="<?= e((string) old('country')) ?>">
                    <div class="hint">Two letter ISO code. Determines the tax applied.</div>
                </div>
            </div>

            <div class="check mb-2">
                <input id="send_welcome" name="send_welcome" type="checkbox" value="1" checked>
                <label for="send_welcome">Send the welcome email</label>
            </div>

            <button class="btn" type="submit">Create customer</button>
        </form>
    </div>
</div>
