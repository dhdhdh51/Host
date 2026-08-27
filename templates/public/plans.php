<?php
/**
 * @var list<array<string,mixed>>                    $categories
 * @var array<string,list<array<string,mixed>>>      $grouped
 * @var string                                       $activeCategory
 * @var int                                          $planCount
 */
?>
<section class="section">
    <div class="section__inner">
        <div class="section__head">
            <h2>Hosting plans</h2>
            <p>All plans include free SSL, automatic setup and access to your own control panel.</p>
        </div>

        <?php if ($categories !== []): ?>
            <div class="tabs" style="justify-content:center;border-bottom:0;margin-bottom:1.75rem">
                <a class="<?= $activeCategory === '' ? 'is-active' : '' ?>" href="<?= e(url('/hosting')) ?>">All plans</a>
                <?php foreach ($categories as $category): ?>
                    <a class="<?= $activeCategory === (string) $category['slug'] ? 'is-active' : '' ?>"
                       href="<?= e(url('/hosting?category=' . urlencode((string) $category['slug']))) ?>">
                        <?= e((string) $category['name']) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($planCount === 0): ?>
            <div class="card">
                <div class="empty">
                    <div class="empty__icon">&#128230;</div>
                    <h3>Nothing to show here yet</h3>
                    <p>
                        <?= $activeCategory !== ''
                            ? 'This category has no published plans right now.'
                            : 'No hosting plans have been published yet.' ?>
                    </p>
                    <?php if ($activeCategory !== ''): ?>
                        <a class="btn btn--ghost" href="<?= e(url('/hosting')) ?>">See all plans</a>
                    <?php else: ?>
                        <a class="btn btn--ghost" href="<?= e(url('/contact')) ?>">Contact us</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php else: ?>
            <?php foreach ($grouped as $categoryName => $plans): ?>
                <?php if (count($grouped) > 1): ?>
                    <h3 style="margin:2rem 0 1rem"><?= e((string) $categoryName) ?></h3>
                <?php endif; ?>
                <div class="plan-grid">
                    <?php foreach ($plans as $plan): ?>
                        <?= view('partials/plan-card', ['plan' => $plan]) ?>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</section>
