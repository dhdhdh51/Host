<?php
/**
 * @var App\Core\Paginator $paginator
 * @var string             $status
 */
$statuses = ['' => 'All tickets', 'open' => 'Open', 'customer_reply' => 'Awaiting our reply',
             'staff_reply' => 'Answered', 'pending' => 'Pending', 'closed' => 'Closed'];
?>
<div class="card">
    <form method="get" action="<?= e(url('/client/tickets')) ?>" class="filters">
        <div class="field">
            <label for="status">Status</label>
            <select id="status" name="status" onchange="this.form.submit()">
                <?php foreach ($statuses as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="btn-row">
            <button class="btn btn--ghost btn--sm" type="submit">Filter</button>
            <a class="btn btn--sm" href="<?= e(url('/client/tickets/new')) ?>">Open a ticket</a>
        </div>
    </form>

    <div class="card__body card__body--flush">
        <?php if ($paginator->isEmpty()): ?>
            <div class="empty">
                <div class="empty__icon">&#128172;</div>
                <h3>No tickets yet</h3>
                <p>Ask us anything about your hosting, billing or a migration - we usually reply within a few hours.</p>
                <a class="btn" href="<?= e(url('/client/tickets/new')) ?>">Open your first ticket</a>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data stack">
                    <thead>
                    <tr><th>Ticket</th><th>Subject</th><th>Department</th><th>Priority</th><th>Status</th><th>Updated</th><th class="actions"></th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($paginator->items as $ticket): ?>
                        <tr>
                            <td data-label="Ticket"><code><?= e((string) $ticket['ticket_number']) ?></code></td>
                            <td data-label="Subject">
                                <a href="<?= e(url('/client/tickets/' . (int) $ticket['id'])) ?>">
                                    <strong><?= e((string) $ticket['subject']) ?></strong>
                                </a>
                            </td>
                            <td data-label="Department"><?= e((string) ($ticket['department_name'] ?? '—')) ?></td>
                            <td data-label="Priority"><?= e(ucfirst((string) $ticket['priority'])) ?></td>
                            <td data-label="Status">
                                <span class="badge badge--<?= e(status_badge((string) $ticket['status'])) ?>">
                                    <?= e(human_status((string) $ticket['status'])) ?>
                                </span>
                            </td>
                            <td data-label="Updated"><?= e(format_date((string) $ticket['updated_at'], true)) ?></td>
                            <td class="actions" data-label="">
                                <a class="btn btn--sm btn--ghost" href="<?= e(url('/client/tickets/' . (int) $ticket['id'])) ?>">Open</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?= view('partials/pagination', ['paginator' => $paginator]) ?>
        <?php endif; ?>
    </div>
</div>
