<?php
$features = [
    ['&#9889;', 'Automatic provisioning', 'A verified payment queues your hosting account instantly. If our control panel is busy, the job retries by itself - your payment is never at risk.'],
    ['&#128274;', 'Free SSL, renewed automatically', 'Certificates are requested for your domain as soon as DNS resolves to our server, then renewed without you doing anything.'],
    ['&#128200;', 'OpenLiteSpeed performance', 'Every account runs on OpenLiteSpeed with modern PHP versions you can switch from the control panel.'],
    ['&#128179;', 'Clear, predictable billing', 'Renewal invoices are raised before the due date with reminders. Nothing is suspended without warning.'],
    ['&#128231;', 'Email and databases included', 'Create mailboxes, databases and FTP users straight from your control panel, within your plan limits.'],
    ['&#128172;', 'Ticketed support with context', 'Open a ticket from your client area and attach screenshots or logs. Our team sees exactly which service you mean.'],
    ['&#128273;', 'Credentials you control', 'Your initial control panel password is revealed on demand in the client area, never emailed in plain text.'],
    ['&#128260;', 'Move up when you grow', 'Change plan or billing cycle whenever you need. We adjust the package on the server for you.'],
];
?>
<section class="hero" style="padding:3rem 1.25rem 2rem">
    <div class="hero__inner">
        <h1>Everything included, nothing hidden</h1>
        <p>The features below are part of every plan - not paid add-ons.</p>
    </div>
</section>

<section class="section">
    <div class="section__inner">
        <div class="feature-grid">
            <?php foreach ($features as [$icon, $title, $description]): ?>
                <div class="feature">
                    <div class="feature__icon"><?= $icon ?></div>
                    <h3><?= e($title) ?></h3>
                    <p><?= e($description) ?></p>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="center mt-3">
            <a class="btn" href="<?= e(url('/hosting')) ?>">See the plans</a>
        </div>
    </div>
</section>
