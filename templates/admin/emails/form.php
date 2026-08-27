<?php
/**
 * @var array<string,mixed> $template
 * @var list<string>        $variables
 */
$id = (int) $template['id'];
?>
<p class="small"><a href="<?= e(url('/admin/emails')) ?>">&larr; All templates</a></p>

<div style="display:grid;gap:1.25rem;grid-template-columns:minmax(0,1.7fr) minmax(0,1fr);align-items:start" class="cart-grid">
    <div class="card">
        <div class="card__head">
            <h2><?= e((string) $template['name']) ?></h2>
            <div class="grow"></div>
            <code class="small"><?= e((string) $template['template_key']) ?></code>
        </div>
        <div class="card__body">
            <form method="post" action="<?= e(url('/admin/emails/' . $id)) ?>">
                <?= csrf_field() ?>
                <div class="field">
                    <label for="name">Template name <span class="req">*</span></label>
                    <input id="name" name="name" type="text" maxlength="120" required value="<?= e((string) $template['name']) ?>">
                </div>
                <div class="field">
                    <label for="subject">Subject <span class="req">*</span></label>
                    <input id="subject" name="subject" type="text" maxlength="255" required value="<?= e((string) $template['subject']) ?>">
                </div>
                <div class="field">
                    <label for="body">Body (HTML) <span class="req">*</span></label>
                    <textarea id="body" name="body" rows="18" required class="mono" spellcheck="false"
                              style="font-size:.8rem"><?= e((string) $template['body']) ?></textarea>
                    <div class="hint">
                        Inner HTML only - the branding wrapper is added automatically. Variables are escaped, except those
                        ending in <code>_html</code> or <code>_table</code>.
                    </div>
                </div>
                <div class="check mb-2">
                    <input id="enabled" name="enabled" type="checkbox" value="1" <?= (int) $template['enabled'] === 1 ? 'checked' : '' ?>>
                    <label for="enabled">Enabled &mdash; unchecking silently skips this notification</label>
                </div>
                <button class="btn" type="submit">Save template</button>
            </form>
        </div>
    </div>

    <div>
        <div class="card">
            <div class="card__head"><h3>Available variables</h3></div>
            <div class="card__body">
                <?php if ($variables === []): ?>
                    <p class="small muted mb-0">No variables are documented for this template.</p>
                <?php else: ?>
                    <p class="small muted">Click to copy. Unknown variables are removed rather than printed raw.</p>
                    <?php foreach ($variables as $variable): ?>
                        <div class="secret mb-1">
                            <code style="font-size:.75rem"><?= e($variable) ?></code>
                            <button class="btn--link tiny" type="button" data-copy="<?= e($variable) ?>">Copy</button>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
                <p class="hint mt-2">
                    Always available: <code>{{brand_name}}</code>, <code>{{company_name}}</code>,
                    <code>{{support_email}}</code>, <code>{{client_area_url}}</code>, <code>{{site_url}}</code>,
                    <code>{{year}}</code>.
                </p>
            </div>
        </div>

        <div class="card">
            <div class="card__head"><h3>Useful classes</h3></div>
            <div class="card__body small">
                <ul style="padding-left:1.1rem;margin:0">
                    <li><code>&lt;a class="btn"&gt;</code> — primary call to action</li>
                    <li><code>&lt;table class="data"&gt;</code> — two column detail table</li>
                    <li><code>&lt;blockquote&gt;</code> — quoted customer message</li>
                    <li><code>class="muted"</code> — secondary text</li>
                </ul>
            </div>
        </div>
    </div>
</div>

<style>@media (max-width: 980px) { .cart-grid { grid-template-columns: 1fr !important; } }</style>
