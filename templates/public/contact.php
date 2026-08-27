<?php
/**
 * @var string $supportEmail
 * @var string $supportPhone
 */
?>
<section class="section">
    <div class="section__inner" style="max-width:900px">
        <div class="section__head">
            <h2>Contact us</h2>
            <p>Existing customer? Opening a ticket from your client area gets a faster, better-informed answer.</p>
        </div>

        <div style="display:grid;gap:1.5rem;grid-template-columns:minmax(0,1.4fr) minmax(0,1fr);align-items:start" class="cart-grid">
            <div class="card">
                <div class="card__head"><h3>Send a message</h3></div>
                <div class="card__body">
                    <form method="post" action="<?= e(url('/contact')) ?>">
                        <?= csrf_field() ?>
                        <div class="form-grid">
                            <div class="field">
                                <label for="name">Your name <span class="req">*</span></label>
                                <input id="name" name="name" type="text" maxlength="120" required value="<?= e((string) old('name')) ?>">
                            </div>
                            <div class="field">
                                <label for="email">Email address <span class="req">*</span></label>
                                <input id="email" name="email" type="email" maxlength="190" required value="<?= e((string) old('email')) ?>">
                            </div>
                            <div class="field full">
                                <label for="subject">Subject <span class="req">*</span></label>
                                <input id="subject" name="subject" type="text" maxlength="190" required value="<?= e((string) old('subject')) ?>">
                            </div>
                            <div class="field full">
                                <label for="message">Message <span class="req">*</span></label>
                                <textarea id="message" name="message" rows="6" maxlength="5000" required><?= e((string) old('message')) ?></textarea>
                                <div class="hint">Please do not include passwords or payment card details.</div>
                            </div>
                        </div>
                        <button class="btn" type="submit">Send message</button>
                    </form>
                </div>
            </div>

            <div class="card">
                <div class="card__head"><h3>Other ways to reach us</h3></div>
                <div class="card__body">
                    <table class="kv">
                        <tbody>
                        <?php if ($supportEmail !== ''): ?>
                            <tr><th>Email</th><td><a href="mailto:<?= e($supportEmail) ?>"><?= e($supportEmail) ?></a></td></tr>
                        <?php endif; ?>
                        <?php if ($supportPhone !== ''): ?>
                            <tr><th>Phone</th><td><?= e($supportPhone) ?></td></tr>
                        <?php endif; ?>
                        <tr><th>Existing customers</th><td><a href="<?= e(url('/client/tickets/new')) ?>">Open a support ticket</a></td></tr>
                        </tbody>
                    </table>
                    <?php if (($address = (string) setting('branding.company_address', '')) !== ''): ?>
                        <p class="small muted mt-2"><?= nl2br(e($address)) ?></p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</section>
