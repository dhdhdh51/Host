<?php
/**
 * @var string $pageTitle
 * @var string $contentHtml  administrator-authored HTML
 * @var bool   $isEmpty
 */
?>
<section class="section">
    <div class="section__inner">
        <div class="prose">
            <h1><?= e($pageTitle) ?></h1>

            <?php if ($isEmpty): ?>
                <div class="alert alert--info">
                    This page has not been written yet. If you are the site administrator, add its content under
                    <strong>Admin &rarr; Settings &rarr; Legal pages</strong>.
                </div>
                <p class="muted">
                    In the meantime, please <a href="<?= e(url('/contact')) ?>">contact us</a> and we will answer any
                    question about this policy directly.
                </p>
            <?php else: ?>
                <?= $contentHtml ?>
            <?php endif; ?>

            <p class="small muted mt-3">Last reviewed by the site administrator. Questions? <a href="<?= e(url('/contact')) ?>">Get in touch</a>.</p>
        </div>
    </div>
</section>
