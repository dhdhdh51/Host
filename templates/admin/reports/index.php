<?php
/**
 * @var array<string,string> $reports
 * @var string $report @var string $from @var string $to @var string $filter
 * @var array{title:string,columns:list<string>,rows:list<list<string>>,summary:array<string,string>} $result
 * @var list<string> $gateways
 * @var string $exportUrl
 */
$statusFilters = [
    'invoices' => ['' => 'All statuses', 'unpaid' => 'Unpaid', 'overdue' => 'Overdue', 'paid' => 'Paid', 'cancelled' => 'Cancelled'],
    'orders'   => ['' => 'All statuses', 'awaiting_payment' => 'Awaiting payment', 'paid' => 'Paid', 'active' => 'Active', 'cancelled' => 'Cancelled'],
    'services' => ['' => 'All statuses', 'active' => 'Active', 'suspended' => 'Suspended', 'terminated' => 'Terminated', 'pending' => 'Pending'],
];
?>
<div class="card">
    <form method="get" action="<?= e(url('/admin/reports')) ?>" class="filters">
        <div class="field field--wide"><label for="report">Report</label>
            <select id="report" name="report" onchange="this.form.submit()">
                <?php foreach ($reports as $key => $label): ?>
                    <option value="<?= e($key) ?>" <?= $report === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select></div>
        <div class="field"><label for="from">From</label><input id="from" name="from" type="date" value="<?= e($from) ?>"></div>
        <div class="field"><label for="to">To</label><input id="to" name="to" type="date" value="<?= e($to) ?>"></div>
        <?php if ($report === 'payments'): ?>
            <div class="field"><label for="filter">Gateway</label>
                <select id="filter" name="filter">
                    <option value="">All gateways</option>
                    <?php foreach ($gateways as $g): ?>
                        <option value="<?= e($g) ?>" <?= $filter === $g ? 'selected' : '' ?>><?= e(ucfirst($g)) ?></option>
                    <?php endforeach; ?>
                </select></div>
        <?php elseif (isset($statusFilters[$report])): ?>
            <div class="field"><label for="filter">Status</label>
                <select id="filter" name="filter">
                    <?php foreach ($statusFilters[$report] as $v => $l): ?>
                        <option value="<?= e($v) ?>" <?= $filter === $v ? 'selected' : '' ?>><?= e($l) ?></option>
                    <?php endforeach; ?>
                </select></div>
        <?php endif; ?>
        <div class="btn-row">
            <button class="btn btn--sm" type="submit">Run report</button>
            <a class="btn btn--ghost btn--sm" href="<?= e(url($exportUrl)) ?>">Export CSV</a>
        </div>
    </form>

    <?php if ($result['summary'] !== []): ?>
        <div class="card__body" style="border-bottom:1px solid var(--line-soft)">
            <div class="stats" style="margin:0">
                <?php foreach ($result['summary'] as $label => $value): ?>
                    <div class="stat stat--accent">
                        <div class="stat__label"><?= e((string) $label) ?></div>
                        <div class="stat__value" style="font-size:1.3rem"><?= e((string) $value) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="card__body card__body--flush">
        <?php if ($result['rows'] === []): ?>
            <div class="empty">
                <div class="empty__icon">&#128202;</div>
                <h3>No data for that range</h3>
                <p>Nothing matched <?= e(format_date($from)) ?> &ndash; <?= e(format_date($to)) ?>. Try a wider date range.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data">
                    <thead><tr><?php foreach ($result['columns'] as $column): ?><th><?= e($column) ?></th><?php endforeach; ?></tr></thead>
                    <tbody>
                    <?php foreach ($result['rows'] as $row): ?>
                        <tr><?php foreach ($row as $cell): ?><td class="small"><?= e((string) $cell) ?></td><?php endforeach; ?></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    <div class="card__foot small muted">
        <?= e((string) count($result['rows'])) ?> row(s). The CSV export includes a UTF-8 BOM and CRLF line endings so it
        opens cleanly in Excel, and cells starting with a formula character are neutralised.
    </div>
</div>
