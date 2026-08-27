<?php
/**
 * @var array<string,mixed>                            $role
 * @var array<string,list<array<string,mixed>>>        $grouped
 * @var list<int>                                      $assigned
 * @var bool                                           $isSuperAdmin
 */
?>
<p class="small"><a href="<?= e(url('/admin/staff')) ?>">&larr; Staff &amp; roles</a></p>

<div class="card" style="max-width:900px">
    <div class="card__head">
        <h2><?= e((string) $role['name']) ?></h2>
        <div class="grow"></div>
        <code class="small"><?= e((string) $role['slug']) ?></code>
    </div>
    <div class="card__body">
        <?php if ($isSuperAdmin): ?>
            <div class="alert alert--info">
                The super administrator role always holds every permission and cannot be edited. Create a separate role if
                you need to restrict someone.
            </div>
        <?php else: ?>
            <p class="small muted">
                Staff see only the areas their permissions allow, and every route re-checks the permission server-side.
                A <code>.manage</code> permission implies the matching <code>.view</code>.
            </p>

            <form method="post" action="<?= e(url('/admin/roles/' . (int) $role['id'])) ?>">
                <?= csrf_field() ?>
                <?php foreach ($grouped as $groupName => $permissions): ?>
                    <fieldset>
                        <legend><?= e((string) $groupName) ?></legend>
                        <?php foreach ($permissions as $permission): ?>
                            <div class="switch-row">
                                <input id="perm<?= e((string) (int) $permission['id']) ?>" name="permissions[]" type="checkbox"
                                       value="<?= e((string) (int) $permission['id']) ?>"
                                    <?= in_array((int) $permission['id'], $assigned, true) ? 'checked' : '' ?>>
                                <div class="switch-row__text">
                                    <strong><?= e((string) $permission['name']) ?></strong>
                                    <span class="small muted"><?= e((string) ($permission['description'] ?? '')) ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </fieldset>
                <?php endforeach; ?>

                <button class="btn" type="submit">Save permissions</button>
            </form>
        <?php endif; ?>
    </div>
</div>
