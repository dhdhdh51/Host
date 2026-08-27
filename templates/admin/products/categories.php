<?php /** @var list<array<string,mixed>> $categories */ ?>
<div style="display:grid;gap:1.25rem;grid-template-columns:minmax(0,1.4fr) minmax(0,1fr);align-items:start" class="cart-grid">
    <div class="card">
        <div class="card__head"><h2>Categories</h2></div>
        <div class="card__body card__body--flush">
            <?php if ($categories === []): ?>
                <div class="empty" style="padding:2rem"><p class="mb-0">No categories yet. Add one on the right.</p></div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data stack">
                        <thead><tr><th>Name</th><th>Slug</th><th>Status</th><th class="right">Order</th><th class="actions"></th></tr></thead>
                        <tbody>
                        <?php foreach ($categories as $category): ?>
                            <tr>
                                <td data-label="Name"><strong><?= e((string) $category['name']) ?></strong></td>
                                <td data-label="Slug"><code><?= e((string) $category['slug']) ?></code></td>
                                <td data-label="Status">
                                    <span class="badge badge--<?= e(status_badge((string) $category['status'])) ?>">
                                        <?= e(human_status((string) $category['status'])) ?>
                                    </span>
                                </td>
                                <td data-label="Order" class="right"><?= e((string) (int) $category['sort_order']) ?></td>
                                <td class="actions" data-label="">
                                    <button class="btn btn--sm btn--ghost" type="button" data-modal-open="cat-modal"
                                            data-modal-heading="Edit category"
                                            data-set-id="<?= e((string) (int) $category['id']) ?>"
                                            data-set-name="<?= e((string) $category['name']) ?>"
                                            data-set-description="<?= e((string) ($category['description'] ?? '')) ?>"
                                            data-set-status="<?= e((string) $category['status']) ?>"
                                            data-set-sort_order="<?= e((string) (int) $category['sort_order']) ?>">Edit</button>
                                    <form method="post" action="<?= e(url('/admin/categories/' . (int) $category['id'] . '/delete')) ?>"
                                          style="display:inline" data-confirm="Delete this category?">
                                        <?= csrf_field() ?>
                                        <button class="btn btn--sm btn--link" type="submit" style="color:var(--danger)">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card__head"><h3>Add a category</h3></div>
        <div class="card__body">
            <form method="post" action="<?= e(url('/admin/categories')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="0">
                <div class="field">
                    <label for="cat-name">Name <span class="req">*</span></label>
                    <input id="cat-name" name="name" type="text" maxlength="120" required>
                </div>
                <div class="field">
                    <label for="cat-desc">Description</label>
                    <textarea id="cat-desc" name="description" rows="3" maxlength="1000"></textarea>
                </div>
                <div class="form-grid">
                    <div class="field">
                        <label for="cat-status">Status</label>
                        <select id="cat-status" name="status"><option value="active">Active</option><option value="hidden">Hidden</option></select>
                    </div>
                    <div class="field">
                        <label for="cat-order">Sort order</label>
                        <input id="cat-order" name="sort_order" type="number" value="0" min="0">
                    </div>
                </div>
                <button class="btn btn--block" type="submit">Add category</button>
            </form>
        </div>
    </div>
</div>

<div class="modal" id="cat-modal">
    <div class="modal__mask"></div>
    <div class="modal__panel">
        <form method="post" action="<?= e(url('/admin/categories')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="">
            <div class="modal__head">
                <h3 data-modal-title>Edit category</h3>
                <button class="modal__close" type="button" data-modal-close>&times;</button>
            </div>
            <div class="modal__body">
                <div class="field">
                    <label for="edit-cat-name">Name <span class="req">*</span></label>
                    <input id="edit-cat-name" name="name" type="text" maxlength="120" required>
                </div>
                <div class="field">
                    <label for="edit-cat-desc">Description</label>
                    <textarea id="edit-cat-desc" name="description" rows="3" maxlength="1000"></textarea>
                </div>
                <div class="form-grid">
                    <div class="field">
                        <label for="edit-cat-status">Status</label>
                        <select id="edit-cat-status" name="status"><option value="active">Active</option><option value="hidden">Hidden</option></select>
                    </div>
                    <div class="field">
                        <label for="edit-cat-order">Sort order</label>
                        <input id="edit-cat-order" name="sort_order" type="number" min="0">
                    </div>
                </div>
            </div>
            <div class="modal__foot">
                <button class="btn btn--ghost" type="button" data-modal-close>Cancel</button>
                <button class="btn" type="submit">Save category</button>
            </div>
        </form>
    </div>
</div>

<style>@media (max-width: 980px) { .cart-grid { grid-template-columns: 1fr !important; } }</style>
