<?php
/**
 * @var App\Core\Paginator $paginator
 * @var string $search @var string $status
 * @var array<string,int> $stats
 * @var list<array<string,mixed>> $departments
 * @var list<array<string,mixed>> $staff
 * @var int $departmentId @var int $assignedTo
 */
?>
<div class="stats">
    <a class="stat stat--warning" href="<?= e(url('/admin/tickets?status=awaiting_staff')) ?>">
        <div class="stat__label">Awaiting our reply</div><div class="stat__value"><?= e((string) $stats['awaiting_staff']) ?></div></a>
    <a class="stat" href="<?= e(url('/admin/tickets')) ?>">
        <div class="stat__label">Open</div><div class="stat__value"><?= e((string) $stats['open']) ?></div></a>
    <div class="stat stat--danger"><div class="stat__label">Unassigned</div><div class="stat__value"><?= e((string) $stats['unassigned']) ?></div></div>
    <div class="stat stat--success"><div class="stat__label">Closed today</div><div class="stat__value"><?= e((string) $stats['closed_today']) ?></div></div>
</div>

<div class="card">
    <form method="get" action="<?= e(url('/admin/tickets')) ?>" class="filters">
        <div class="field field--wide"><label for="q">Search</label>
            <input id="q" name="q" type="search" value="<?= e($search) ?>" placeholder="Ticket number, subject or email"></div>
        <div class="field"><label for="status">Status</label>
            <select id="status" name="status">
                <?php foreach (['' => 'All', 'awaiting_staff' => 'Awaiting our reply', 'open' => 'Open',
                                'customer_reply' => 'Customer replied', 'staff_reply' => 'Answered',
                                'pending' => 'Pending', 'closed' => 'Closed'] as $v => $l): ?>
                    <option value="<?= e($v) ?>" <?= $status === $v ? 'selected' : '' ?>><?= e($l) ?></option>
                <?php endforeach; ?>
            </select></div>
        <div class="field"><label for="department_id">Department</label>
            <select id="department_id" name="department_id">
                <option value="">All</option>
                <?php foreach ($departments as $d): ?>
                    <option value="<?= e((string) (int) $d['id']) ?>" <?= $departmentId === (int) $d['id'] ? 'selected' : '' ?>><?= e((string) $d['name']) ?></option>
                <?php endforeach; ?>
            </select></div>
        <div class="field"><label for="assigned_to">Assignee</label>
            <select id="assigned_to" name="assigned_to">
                <option value="">Anyone</option>
                <?php foreach ($staff as $s): ?>
                    <option value="<?= e((string) (int) $s['id']) ?>" <?= $assignedTo === (int) $s['id'] ? 'selected' : '' ?>>
                        <?= e(trim(((string) $s['first_name']) . ' ' . ((string) $s['last_name']))) ?>
                    </option>
                <?php endforeach; ?>
            </select></div>
        <div class="btn-row"><button class="btn btn--sm" type="submit">Filter</button>
            <a class="btn btn--ghost btn--sm" href="<?= e(url('/admin/tickets')) ?>">Reset</a></div>
    </form>
    <div class="card__body card__body--flush">
        <?php if ($paginator->isEmpty()): ?>
            <div class="empty"><div class="empty__icon">&#128172;</div><h3>No tickets found</h3>
                <p>Tickets opened from the client area appear here, sorted so unanswered ones come first.</p></div>
        <?php else: ?>
            <div class="table-wrap"><table class="data stack">
                <thead><tr><th>Ticket</th><th>Subject</th><th>Customer</th><th>Department</th><th>Priority</th><th>Assignee</th><th>Status</th><th>Updated</th><th class="actions"></th></tr></thead>
                <tbody>
                <?php foreach ($paginator->items as $ticket): ?>
                    <tr>
                        <td data-label="Ticket"><code><?= e((string) $ticket['ticket_number']) ?></code></td>
                        <td data-label="Subject"><a href="<?= e(url('/admin/tickets/' . (int) $ticket['id'])) ?>">
                            <strong><?= e((string) $ticket['subject']) ?></strong></a></td>
                        <td data-label="Customer" class="small">
                            <a href="<?= e(url('/admin/customers/' . (int) $ticket['user_id'])) ?>">
                                <?= e(trim(((string) $ticket['first_name']) . ' ' . ((string) $ticket['last_name']))) ?></a></td>
                        <td data-label="Department" class="small"><?= e((string) ($ticket['department_name'] ?? '—')) ?></td>
                        <td data-label="Priority">
                            <span class="badge badge--<?= in_array((string) $ticket['priority'], ['urgent', 'high'], true) ? 'danger' : 'muted' ?>">
                                <?= e(ucfirst((string) $ticket['priority'])) ?></span></td>
                        <td data-label="Assignee" class="small"><?= e((string) ($ticket['assignee_name'] ?? 'Unassigned')) ?></td>
                        <td data-label="Status">
                            <span class="badge badge--<?= e(status_badge((string) $ticket['status'])) ?>"><?= e(human_status((string) $ticket['status'])) ?></span></td>
                        <td data-label="Updated" class="small nowrap"><?= e(format_date((string) $ticket['updated_at'], true)) ?></td>
                        <td class="actions" data-label=""><a class="btn btn--sm btn--ghost" href="<?= e(url('/admin/tickets/' . (int) $ticket['id'])) ?>">Open</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody></table></div>
            <?= view('partials/pagination', ['paginator' => $paginator]) ?>
        <?php endif; ?>
    </div>
</div>
