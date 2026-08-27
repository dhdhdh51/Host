<?php
/**
 * @var list<array<string,mixed>> $customers
 * @var string                    $dueDefault
 */
?>
<p class="small"><a href="<?= e(url('/admin/invoices')) ?>">&larr; All invoices</a></p>

<div class="card" style="max-width:840px">
    <div class="card__head"><h2>Create an invoice</h2></div>
    <div class="card__body">
        <p class="small muted">
            For ad-hoc charges such as migrations or one-off work. Tax is applied automatically from the customer's
            billing address. Hosting renewals are invoiced by the billing cron and do not need to be created here.
        </p>

        <form method="post" action="<?= e(url('/admin/invoices')) ?>">
            <?= csrf_field() ?>

            <div class="form-grid">
                <div class="field">
                    <label for="user_id">Customer <span class="req">*</span></label>
                    <select id="user_id" name="user_id" required>
                        <option value="">Choose a customer</option>
                        <?php foreach ($customers as $customer): ?>
                            <option value="<?= e((string) (int) $customer['id']) ?>">
                                <?= e(trim(((string) $customer['first_name']) . ' ' . ((string) $customer['last_name']))) ?>
                                &mdash; <?= e((string) $customer['email']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="due_date">Due date <span class="req">*</span></label>
                    <input id="due_date" name="due_date" type="date" required value="<?= e($dueDefault) ?>">
                </div>
            </div>

            <fieldset>
                <legend>Line items</legend>
                <div id="items">
                    <?php for ($i = 0; $i < 3; $i++): ?>
                        <div class="form-grid" style="grid-template-columns:minmax(0,3fr) minmax(0,1fr)">
                            <div class="field">
                                <label>Description<?= $i === 0 ? ' <span class="req">*</span>' : '' ?></label>
                                <input name="item_description[]" type="text" maxlength="255"
                                       placeholder="<?= $i === 0 ? 'Website migration' : 'Optional' ?>" <?= $i === 0 ? 'required' : '' ?>>
                            </div>
                            <div class="field">
                                <label>Amount</label>
                                <input name="item_amount[]" type="number" step="0.01" min="0" placeholder="0.00">
                            </div>
                        </div>
                    <?php endfor; ?>
                </div>
                <p class="hint">Rows with no description or a zero amount are ignored.</p>
            </fieldset>

            <div class="field">
                <label for="notes">Invoice note</label>
                <textarea id="notes" name="notes" rows="3" maxlength="2000"></textarea>
            </div>

            <div class="check mb-2">
                <input id="send_email" name="send_email" type="checkbox" value="1" checked>
                <label for="send_email">Email the invoice to the customer</label>
            </div>

            <button class="btn" type="submit">Create invoice</button>
        </form>
    </div>
</div>
