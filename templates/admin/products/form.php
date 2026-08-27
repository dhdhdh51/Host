<?php
/**
 * @var array<string,mixed>|null                                              $product
 * @var array<string,array<string,mixed>>                                     $pricing keyed by cycle
 * @var list<array<string,mixed>>                                             $categories
 * @var list<array<string,mixed>>                                             $servers
 * @var array<string,string>                                                  $cycles
 */
$isNew  = $product === null;
$action = $isNew ? url('/admin/products') : url('/admin/products/' . (int) $product['id']);

$value = static function (string $key, mixed $default = '') use ($product): string {
    $old = old($key, null);
    if ($old !== null && $old !== '') {
        return (string) $old;
    }

    return (string) ($product[$key] ?? $default);
};
$checked = static function (string $key, bool $default) use ($product, $isNew): bool {
    if ($isNew) {
        return $default;
    }

    return (int) ($product[$key] ?? 0) === 1;
};
?>
<p class="small"><a href="<?= e(url('/admin/products')) ?>">&larr; All products</a></p>

<form method="post" action="<?= e($action) ?>">
    <?= csrf_field() ?>

    <div style="display:grid;gap:1.25rem;grid-template-columns:minmax(0,1.5fr) minmax(0,1fr);align-items:start" class="cart-grid">
        <div>
            <div class="card">
                <div class="card__head"><h2><?= $isNew ? 'New product' : e((string) $product['name']) ?></h2></div>
                <div class="card__body">
                    <div class="form-grid">
                        <div class="field full">
                            <label for="name">Product name <span class="req">*</span></label>
                            <input id="name" name="name" type="text" maxlength="150" required value="<?= e($value('name')) ?>">
                            <div class="hint">Shown to customers on the store and on their invoices.</div>
                        </div>

                        <div class="field">
                            <label for="category_id">Category</label>
                            <select id="category_id" name="category_id">
                                <option value="0">Uncategorised</option>
                                <?php foreach ($categories as $category): ?>
                                    <option value="<?= e((string) (int) $category['id']) ?>"
                                        <?= (int) ($product['category_id'] ?? 0) === (int) $category['id'] ? 'selected' : '' ?>>
                                        <?= e((string) $category['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="field">
                            <label for="status">Status <span class="req">*</span></label>
                            <select id="status" name="status" required>
                                <?php foreach (['active' => 'Active - on sale', 'hidden' => 'Hidden - not listed', 'retired' => 'Retired - existing services only'] as $key => $label): ?>
                                    <option value="<?= e($key) ?>" <?= $value('status', 'active') === $key ? 'selected' : '' ?>>
                                        <?= e($label) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="field full">
                            <label for="short_description">Short description</label>
                            <input id="short_description" name="short_description" type="text" maxlength="255"
                                   value="<?= e($value('short_description')) ?>">
                            <div class="hint">One line shown on the pricing card.</div>
                        </div>

                        <div class="field full">
                            <label for="description">Full description</label>
                            <textarea id="description" name="description" rows="5" maxlength="20000"><?= e($value('description')) ?></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card__head"><h3>Pricing</h3></div>
                <div class="card__body">
                    <p class="small muted">
                        Enable only the cycles you want to sell. A cycle with no price cannot be ordered. These figures are
                        the only source of truth for what a customer is charged - nothing from the browser can override them.
                    </p>
                    <div class="table-wrap">
                        <table class="data">
                            <thead><tr><th>Billing cycle</th><th>Price</th><th>Setup fee</th><th class="center">Enabled</th></tr></thead>
                            <tbody>
                            <?php foreach ($cycles as $cycle => $label): ?>
                                <?php $row = $pricing[$cycle] ?? null; ?>
                                <tr>
                                    <td><strong><?= e($label) ?></strong>
                                        <?php if (cycle_months($cycle) > 1): ?>
                                            <div class="tiny muted"><?= e((string) cycle_months($cycle)) ?> months</div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <input name="price_<?= e($cycle) ?>" type="number" step="0.01" min="0"
                                               value="<?= e($row !== null ? number_format((float) $row['price'], 2, '.', '') : '0.00') ?>">
                                    </td>
                                    <td>
                                        <input name="setup_<?= e($cycle) ?>" type="number" step="0.01" min="0"
                                               value="<?= e($row !== null ? number_format((float) $row['setup_fee'], 2, '.', '') : '0.00') ?>">
                                    </td>
                                    <td class="center">
                                        <input name="enabled_<?= e($cycle) ?>" type="checkbox" value="1"
                                            <?= $row !== null && (int) $row['enabled'] === 1 ? 'checked' : '' ?>>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card__head"><h3>Advertised limits</h3></div>
                <div class="card__body">
                    <p class="small muted">
                        These are display values shown to customers. The real limits are enforced by the CyberPanel package
                        you map below, so keep the two consistent.
                    </p>
                    <div class="form-grid form-grid--3">
                        <?php
                        $limits = [
                            'disk_limit'       => ['Disk space', '10 GB'],
                            'bandwidth_limit'  => ['Bandwidth', '100 GB'],
                            'domains_limit'    => ['Websites', '1'],
                            'subdomains_limit' => ['Subdomains', '10'],
                            'databases_limit'  => ['Databases', '5'],
                            'email_accounts'   => ['Email accounts', '10'],
                            'ftp_accounts'     => ['FTP accounts', '5'],
                        ];
                        ?>
                        <?php foreach ($limits as $key => [$label, $placeholder]): ?>
                            <div class="field">
                                <label for="<?= e($key) ?>"><?= e($label) ?></label>
                                <input id="<?= e($key) ?>" name="<?= e($key) ?>" type="text" maxlength="40"
                                       placeholder="<?= e($placeholder) ?>" value="<?= e($value($key)) ?>">
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <div>
            <div class="card">
                <div class="card__head"><h3>Provisioning</h3></div>
                <div class="card__body">
                    <div class="field">
                        <label for="cyberpanel_package">CyberPanel package <span class="req">*</span></label>
                        <input id="cyberpanel_package" name="cyberpanel_package" type="text" maxlength="120"
                               value="<?= e($value('cyberpanel_package')) ?>" placeholder="premium_10gb">
                        <div class="hint">
                            Must match a package name that exists in CyberPanel exactly. Open a server and use
                            "Fetch packages" to see the available names.
                        </div>
                    </div>

                    <div class="field">
                        <label for="server_id">Server</label>
                        <select id="server_id" name="server_id">
                            <option value="0">Auto-select least loaded</option>
                            <?php foreach ($servers as $server): ?>
                                <option value="<?= e((string) (int) $server['id']) ?>"
                                    <?= (int) ($product['server_id'] ?? 0) === (int) $server['id'] ? 'selected' : '' ?>>
                                    <?= e((string) $server['name']) ?> (<?= e((string) $server['status']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="hint">Leave on auto unless this plan must live on specific hardware.</div>
                    </div>

                    <div class="field">
                        <label for="php_selection">PHP version</label>
                        <input id="php_selection" name="php_selection" type="text" maxlength="20"
                               value="<?= e($value('php_selection', (string) setting('cyberpanel.default_php', 'PHP 8.2'))) ?>">
                        <div class="hint">Exactly as CyberPanel names it, e.g. "PHP 8.2".</div>
                    </div>

                    <div class="switch-row">
                        <input id="auto_provision" name="auto_provision" type="checkbox" value="1" <?= $checked('auto_provision', true) ? 'checked' : '' ?>>
                        <div class="switch-row__text">
                            <strong>Provision automatically</strong>
                            <span class="small muted">Create the hosting account as soon as payment is verified.</span>
                        </div>
                    </div>
                    <div class="switch-row">
                        <input id="requires_domain" name="requires_domain" type="checkbox" value="1" <?= $checked('requires_domain', true) ? 'checked' : '' ?>>
                        <div class="switch-row__text">
                            <strong>Requires a domain</strong>
                            <span class="small muted">The customer must supply a domain at order time.</span>
                        </div>
                    </div>
                    <div class="switch-row">
                        <input id="ssl_included" name="ssl_included" type="checkbox" value="1" <?= $checked('ssl_included', true) ? 'checked' : '' ?>>
                        <div class="switch-row__text">
                            <strong>Free SSL included</strong>
                            <span class="small muted">Attempt certificate issuance after setup.</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card__head"><h3>Billing options</h3></div>
                <div class="card__body">
                    <div class="form-grid">
                        <div class="field">
                            <label for="setup_fee">Default setup fee</label>
                            <input id="setup_fee" name="setup_fee" type="number" step="0.01" min="0"
                                   value="<?= e($value('setup_fee', '0.00')) ?>">
                            <div class="hint">Used when a cycle has no setup fee of its own.</div>
                        </div>
                        <div class="field">
                            <label for="trial_days">Trial days</label>
                            <input id="trial_days" name="trial_days" type="number" min="0" max="365"
                                   value="<?= e($value('trial_days', '0')) ?>">
                            <div class="hint">0 disables the trial.</div>
                        </div>
                        <div class="field">
                            <label for="stock_limit">Stock limit</label>
                            <input id="stock_limit" name="stock_limit" type="number" min="-1"
                                   value="<?= e($value('stock_limit', '-1')) ?>">
                            <div class="hint">-1 means unlimited.</div>
                        </div>
                        <div class="field">
                            <label for="sort_order">Sort order</label>
                            <input id="sort_order" name="sort_order" type="number" min="0"
                                   value="<?= e($value('sort_order', '0')) ?>">
                        </div>
                    </div>

                    <div class="switch-row">
                        <input id="taxable" name="taxable" type="checkbox" value="1" <?= $checked('taxable', true) ? 'checked' : '' ?>>
                        <div class="switch-row__text">
                            <strong>Taxable</strong>
                            <span class="small muted">Apply the configured tax rules to this product.</span>
                        </div>
                    </div>
                    <div class="switch-row">
                        <input id="is_featured" name="is_featured" type="checkbox" value="1" <?= $checked('is_featured', false) ? 'checked' : '' ?>>
                        <div class="switch-row__text">
                            <strong>Feature on the home page</strong>
                            <span class="small muted">Highlighted as "most popular".</span>
                        </div>
                    </div>
                </div>
                <div class="card__foot">
                    <button class="btn btn--block" type="submit"><?= $isNew ? 'Create product' : 'Save product' ?></button>
                </div>
            </div>

            <?php if (!$isNew): ?>
                <div class="card">
                    <div class="card__head"><h3>Danger zone</h3></div>
                    <div class="card__body">
                        <p class="small muted">
                            Products with live services are retired instead of deleted, so existing customers keep billing
                            normally.
                        </p>
                    </div>
                    <div class="card__foot">
                        <button class="btn btn--danger btn--sm btn--block" type="submit"
                                form="delete-product">Delete this product</button>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</form>

<?php if (!$isNew): ?>
    <form method="post" id="delete-product" action="<?= e(url('/admin/products/' . (int) $product['id'] . '/delete')) ?>"
          data-confirm="Delete this product? Products with live services are retired instead.">
        <?= csrf_field() ?>
    </form>
<?php endif; ?>

<style>@media (max-width: 980px) { .cart-grid { grid-template-columns: 1fr !important; } }</style>
