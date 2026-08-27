<?php
/**
 * @var string $message
 * @var string $brandName
 */
?>
<div class="auth__brand">
    <div class="sidebar__mark" style="margin:0 auto .6rem"><?= e(strtoupper(substr($brandName, 0, 1))) ?></div>
    <h1><?= e($brandName) ?></h1>
</div>
<div class="auth__panel center">
    <div class="empty__icon" style="margin:0 auto 1rem">&#128295;</div>
    <h2 style="font-size:1.15rem">Back shortly</h2>
    <p class="muted"><?= e($message) ?></p>
    <p class="small muted">Existing hosting services are unaffected by this maintenance window.</p>
</div>
