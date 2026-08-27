<?php
/**
 * @var list<array<string,mixed>> $departments
 * @var list<array<string,mixed>> $services
 * @var bool                      $attachments
 * @var int                       $maxFiles
 * @var int                       $maxMb
 * @var string                    $allowedExt
 */
?>
<p class="small"><a href="<?= e(url('/client/tickets')) ?>">&larr; All tickets</a></p>

<div class="card" style="max-width:780px">
    <div class="card__head"><h2>Open a support ticket</h2></div>
    <div class="card__body">
        <form method="post" action="<?= e(url('/client/tickets')) ?>" enctype="multipart/form-data">
            <?= csrf_field() ?>

            <div class="form-grid">
                <div class="field">
                    <label for="department_id">Department <span class="req">*</span></label>
                    <select id="department_id" name="department_id" required>
                        <?php foreach ($departments as $department): ?>
                            <option value="<?= e((string) (int) $department['id']) ?>"><?= e((string) $department['name']) ?></option>
                        <?php endforeach; ?>
                        <?php if ($departments === []): ?>
                            <option value="0">General support</option>
                        <?php endif; ?>
                    </select>
                </div>

                <div class="field">
                    <label for="priority">Priority <span class="req">*</span></label>
                    <select id="priority" name="priority" required>
                        <option value="low">Low - question, no rush</option>
                        <option value="medium" selected>Medium - normal issue</option>
                        <option value="high">High - site partly broken</option>
                        <option value="urgent">Urgent - site down</option>
                    </select>
                </div>

                <div class="field full">
                    <label for="service_id">Related service</label>
                    <select id="service_id" name="service_id">
                        <option value="0">Not about a specific service</option>
                        <?php foreach ($services as $service): ?>
                            <option value="<?= e((string) (int) $service['id']) ?>">
                                <?= e((string) $service['domain']) ?> (<?= e(human_status((string) $service['status'])) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="hint">Choosing a service lets us look at the right account straight away.</div>
                </div>

                <div class="field full">
                    <label for="subject">Subject <span class="req">*</span></label>
                    <input id="subject" name="subject" type="text" maxlength="190" required
                           value="<?= e((string) old('subject')) ?>">
                </div>

                <div class="field full">
                    <label for="message">How can we help? <span class="req">*</span></label>
                    <textarea id="message" name="message" rows="8" maxlength="20000" required
                              placeholder="Describe what you expected, what happened, and any error message you saw."><?= e((string) old('message')) ?></textarea>
                    <div class="hint">Never include passwords or card details - we will never ask for them.</div>
                </div>

                <?php if ($attachments): ?>
                    <div class="field full">
                        <label for="attachments">Attachments</label>
                        <input id="attachments" name="attachments[]" type="file" multiple>
                        <div class="hint">
                            Up to <?= e((string) $maxFiles) ?> file(s), max <?= e((string) $maxMb) ?> MB each.
                            Allowed types: <?= e($allowedExt) ?>.
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <button class="btn" type="submit">Send ticket</button>
        </form>
    </div>
</div>
