<?php
/**
 * Flash messages + validation summary.
 *
 * @var list<array{type:string,message:string}> $flash
 */
$validationErrors = errors();
?>
<?php foreach ($flash ?? [] as $message): ?>
    <div class="alert alert--<?= e($message['type'] === 'error' ? 'error' : $message['type']) ?>">
        <?= e($message['message']) ?>
    </div>
<?php endforeach; ?>

<?php if ($validationErrors !== []): ?>
    <div class="alert alert--error">
        <strong>Please correct the following:</strong>
        <ul>
            <?php foreach ($validationErrors as $error): ?>
                <li><?= e(is_array($error) ? reset($error) : $error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>
