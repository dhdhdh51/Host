<?php
/**
 * @var list<array<string,mixed>> $plans
 * @var int                       $totalPlans
 * @var string                    $brandName
 */
?>
<section class="hero">
    <div class="hero__inner">
        <h1>Fast, managed hosting with instant setup</h1>
        <p>
            Every plan runs on OpenLiteSpeed with free SSL, automatic provisioning and a control panel you actually own.
            Order in a minute, and your account is created the moment your payment clears.
        </p>
        <div class="hero__cta">
            <a class="btn" href="<?= e(url('/hosting')) ?>">See hosting plans</a>
            <a class="btn btn--ghost" href="<?= e(url('/features')) ?>">What is included</a>
        </div>
        <div class="hero__pills">
            <span>&#10003; Automatic account setup</span>
            <span>&#10003; Free SSL certificates</span>
            <span>&#10003; Self-service control panel</span>
            <span>&#10003; Human support</span>
        </div>
    </div>
</section>

<section class="section">
    <div class="section__inner">
        <div class="section__head">
            <h2>Popular hosting plans</h2>
            <p>Transparent pricing, no forced upsells. Change plan whenever your site grows.</p>
        </div>

        <?php if ($plans === []): ?>
            <div class="card">
                <div class="empty">
                    <div class="empty__icon">&#128230;</div>
                    <h3>No plans published yet</h3>
                    <p>
                        Hosting plans appear here as soon as they are added. If you are the administrator, create a product
                        under Admin &rarr; Products and give it a price.
                    </p>
                    <a class="btn btn--ghost" href="<?= e(url('/contact')) ?>">Contact us</a>
                </div>
            </div>
        <?php else: ?>
            <div class="plan-grid">
                <?php foreach ($plans as $plan): ?>
                    <?= view('partials/plan-card', ['plan' => $plan]) ?>
                <?php endforeach; ?>
            </div>

            <?php if ($totalPlans > count($plans)): ?>
                <p class="center mt-3">
                    <a class="btn btn--ghost" href="<?= e(url('/hosting')) ?>">
                        View all <?= e((string) $totalPlans) ?> plans
                    </a>
                </p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>

<section class="section section--alt">
    <div class="section__inner">
        <div class="section__head">
            <h2>Built for people who dislike waiting</h2>
            <p>Ordering, payment, setup and renewals are automated end to end.</p>
        </div>
        <div class="feature-grid">
            <div class="feature">
                <div class="feature__icon">&#9889;</div>
                <h3>Setup while you finish your coffee</h3>
                <p>Your hosting account is created automatically once payment is confirmed by the gateway - typically within a minute.</p>
            </div>
            <div class="feature">
                <div class="feature__icon">&#128274;</div>
                <h3>SSL out of the box</h3>
                <p>Certificates are requested for your domain as soon as DNS points at us, and renew on their own.</p>
            </div>
            <div class="feature">
                <div class="feature__icon">&#128179;</div>
                <h3>Billing without surprises</h3>
                <p>Renewal invoices arrive before the due date with clear reminders, so nothing is ever switched off unexpectedly.</p>
            </div>
            <div class="feature">
                <div class="feature__icon">&#128172;</div>
                <h3>Support that reads your ticket</h3>
                <p>Open a ticket from your client area, attach a screenshot, and talk to someone who can see your service.</p>
            </div>
        </div>
    </div>
</section>

<section class="section">
    <div class="section__inner center">
        <h2>Ready to move in?</h2>
        <p class="muted">Create an account, pick a plan, and point your domain at us.</p>
        <div class="hero__cta">
            <a class="btn" href="<?= e(url('/hosting')) ?>">Choose a plan</a>
            <a class="btn btn--ghost" href="<?= e(url('/contact')) ?>">Ask a question</a>
        </div>
    </div>
</section>
