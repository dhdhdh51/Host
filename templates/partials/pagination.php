<?php
/**
 * Server side pagination control.
 *
 * @var App\Core\Paginator $paginator
 */
if (!isset($paginator) || !$paginator instanceof App\Core\Paginator) {
    return;
}
?>
<div class="flex-between" style="padding:.85rem 1.15rem;border-top:1px solid var(--line-soft)">
    <div class="small muted">
        <?php if ($paginator->total === 0): ?>
            No records
        <?php else: ?>
            Showing <?= e((string) $paginator->from()) ?>&ndash;<?= e((string) $paginator->to()) ?>
            of <?= e(number_format($paginator->total)) ?>
        <?php endif; ?>
    </div>

    <?php if ($paginator->hasPages()): ?>
        <nav class="pagination" aria-label="Pagination">
            <?php if ($paginator->page > 1): ?>
                <a href="<?= e($paginator->urlFor($paginator->page - 1)) ?>" rel="prev">Previous</a>
            <?php else: ?>
                <span class="is-disabled">Previous</span>
            <?php endif; ?>

            <?php if ($paginator->page > 3): ?>
                <a href="<?= e($paginator->urlFor(1)) ?>">1</a>
                <span class="is-disabled">&hellip;</span>
            <?php endif; ?>

            <?php foreach ($paginator->window(2) as $page): ?>
                <?php if ($page === $paginator->page): ?>
                    <span class="is-current" aria-current="page"><?= e((string) $page) ?></span>
                <?php else: ?>
                    <a href="<?= e($paginator->urlFor($page)) ?>"><?= e((string) $page) ?></a>
                <?php endif; ?>
            <?php endforeach; ?>

            <?php if ($paginator->page < $paginator->lastPage() - 2): ?>
                <span class="is-disabled">&hellip;</span>
                <a href="<?= e($paginator->urlFor($paginator->lastPage())) ?>"><?= e((string) $paginator->lastPage()) ?></a>
            <?php endif; ?>

            <?php if ($paginator->page < $paginator->lastPage()): ?>
                <a href="<?= e($paginator->urlFor($paginator->page + 1)) ?>" rel="next">Next</a>
            <?php else: ?>
                <span class="is-disabled">Next</span>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
</div>
