<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\InvoiceRepository;
use App\Repositories\OrderRepository;
use App\Repositories\PaymentRepository;
use App\Repositories\ProductRepository;
use App\Repositories\ServiceRepository;

/**
 * Reporting queries plus CSV export.
 *
 * Every report is bounded by a date range and returns rows shaped for both the
 * HTML table and the CSV download, so the two can never disagree.
 */
final class ReportService
{
    private Database $db;

    private OrderRepository $orders;

    private InvoiceRepository $invoices;

    private PaymentRepository $payments;

    private ServiceRepository $services;

    private ProductRepository $products;

    public function __construct(
        ?Database $db = null,
        ?OrderRepository $orders = null,
        ?InvoiceRepository $invoices = null,
        ?PaymentRepository $payments = null,
        ?ServiceRepository $services = null,
        ?ProductRepository $products = null
    ) {
        $this->db       = $db ?? Database::instance();
        $this->orders   = $orders ?? new OrderRepository();
        $this->invoices = $invoices ?? new InvoiceRepository();
        $this->payments = $payments ?? new PaymentRepository();
        $this->services = $services ?? new ServiceRepository();
        $this->products = $products ?? new ProductRepository();
    }

    /**
     * @return array<string,string> report key => label
     */
    public static function available(): array
    {
        return [
            'revenue'             => 'Revenue',
            'payments'            => 'Payments',
            'invoices'            => 'Invoices',
            'outstanding'         => 'Outstanding invoices',
            'orders'              => 'Orders',
            'customers'           => 'Customers',
            'services'            => 'Services',
            'expired_services'    => 'Expired & cancelled services',
            'suspended_services'  => 'Suspended services',
            'failed_provisioning' => 'Failed provisioning',
            'product_sales'       => 'Product sales',
        ];
    }

    /**
     * @return array{title:string,columns:list<string>,rows:list<list<string>>,summary:array<string,string>}
     */
    public function build(string $report, string $from, string $to, string $filter = ''): array
    {
        return match ($report) {
            'payments'            => $this->paymentsReport($from, $to, $filter),
            'invoices'            => $this->invoicesReport($from, $to, $filter),
            'outstanding'         => $this->outstandingReport(),
            'orders'              => $this->ordersReport($from, $to, $filter),
            'customers'           => $this->customersReport($from, $to),
            'services'            => $this->servicesReport($from, $to, $filter),
            'expired_services'    => $this->servicesByStatusReport(['terminated', 'cancelled'], 'Expired & cancelled services'),
            'suspended_services'  => $this->servicesByStatusReport(['suspended'], 'Suspended services'),
            'failed_provisioning' => $this->failedProvisioningReport(),
            'product_sales'       => $this->productSalesReport($from, $to),
            default               => $this->revenueReport($from, $to),
        };
    }

    /**
     * @return array{title:string,columns:list<string>,rows:list<list<string>>,summary:array<string,string>}
     */
    private function revenueReport(string $from, string $to): array
    {
        $rows = $this->db->select(
            'SELECT DATE(paid_at) AS day,
                    COUNT(*) AS payments,
                    COALESCE(SUM(amount),0) AS gross,
                    COALESCE(SUM(refunded_amount),0) AS refunded,
                    COALESCE(SUM(amount - refunded_amount),0) AS net
             FROM payments
             WHERE status IN ("completed","partially_refunded") AND paid_at BETWEEN ? AND ?
             GROUP BY DATE(paid_at) ORDER BY day DESC',
            [$from . ' 00:00:00', $to . ' 23:59:59']
        );

        $gross = 0.0;
        $net   = 0.0;
        $out   = [];
        foreach ($rows as $row) {
            $gross += (float) $row['gross'];
            $net   += (float) $row['net'];
            $out[]  = [
                format_date((string) $row['day']),
                (string) (int) $row['payments'],
                number_format((float) $row['gross'], 2),
                number_format((float) $row['refunded'], 2),
                number_format((float) $row['net'], 2),
            ];
        }

        return [
            'title'   => 'Revenue',
            'columns' => ['Date', 'Payments', 'Gross', 'Refunded', 'Net'],
            'rows'    => $out,
            'summary' => [
                'Gross collected' => money($gross),
                'Net collected'   => money($net),
                'Days with sales' => (string) count($out),
            ],
        ];
    }

    /**
     * @return array{title:string,columns:list<string>,rows:list<list<string>>,summary:array<string,string>}
     */
    private function paymentsReport(string $from, string $to, string $gateway): array
    {
        $rows  = $this->payments->report($from, $to, $gateway);
        $total = 0.0;
        $out   = [];

        foreach ($rows as $row) {
            $total += (float) $row['amount'] - (float) $row['refunded_amount'];
            $out[]  = [
                format_date((string) ($row['paid_at'] ?? ''), true),
                (string) $row['invoice_number'],
                (string) $row['customer'],
                (string) $row['email'],
                ucfirst((string) $row['gateway']),
                (string) $row['transaction_id'],
                number_format((float) $row['amount'], 2),
                number_format((float) $row['refunded_amount'], 2),
                human_status((string) $row['status']),
            ];
        }

        return [
            'title'   => 'Payments',
            'columns' => ['Paid at', 'Invoice', 'Customer', 'Email', 'Gateway', 'Reference', 'Amount', 'Refunded', 'Status'],
            'rows'    => $out,
            'summary' => ['Net received' => money($total), 'Payments' => (string) count($out)],
        ];
    }

    /**
     * @return array{title:string,columns:list<string>,rows:list<list<string>>,summary:array<string,string>}
     */
    private function invoicesReport(string $from, string $to, string $status): array
    {
        $rows  = $this->invoices->report($from, $to, $status);
        $total = 0.0;
        $paid  = 0.0;
        $out   = [];

        foreach ($rows as $row) {
            $total += (float) $row['total'];
            $paid  += (float) $row['paid_amount'];
            $out[]  = [
                (string) $row['invoice_number'],
                format_date((string) $row['issue_date']),
                format_date((string) $row['due_date']),
                (string) $row['customer'],
                human_status((string) $row['status']),
                number_format((float) $row['subtotal'], 2),
                number_format((float) $row['discount'], 2),
                number_format((float) $row['tax'], 2),
                number_format((float) $row['total'], 2),
                number_format((float) $row['paid_amount'], 2),
                number_format((float) $row['balance'], 2),
            ];
        }

        return [
            'title'   => 'Invoices',
            'columns' => ['Invoice', 'Issued', 'Due', 'Customer', 'Status', 'Subtotal', 'Discount', 'Tax', 'Total', 'Paid', 'Balance'],
            'rows'    => $out,
            'summary' => [
                'Invoiced'  => money($total),
                'Collected' => money($paid),
                'Invoices'  => (string) count($out),
            ],
        ];
    }

    /**
     * @return array{title:string,columns:list<string>,rows:list<list<string>>,summary:array<string,string>}
     */
    private function outstandingReport(): array
    {
        $rows = $this->db->select(
            'SELECT i.invoice_number, i.due_date, i.total, i.paid_amount, i.balance, i.currency, i.status,
                    DATEDIFF(UTC_DATE(), i.due_date) AS days_overdue,
                    CONCAT(u.first_name," ",u.last_name) AS customer, u.email
             FROM invoices i INNER JOIN users u ON u.id = i.user_id
             WHERE i.status IN ("unpaid","overdue","partially_paid")
             ORDER BY i.due_date ASC'
        );

        $total = 0.0;
        $out   = [];
        foreach ($rows as $row) {
            $total += (float) $row['balance'];
            $out[]  = [
                (string) $row['invoice_number'],
                format_date((string) $row['due_date']),
                (int) $row['days_overdue'] > 0 ? (string) (int) $row['days_overdue'] : '0',
                (string) $row['customer'],
                (string) $row['email'],
                human_status((string) $row['status']),
                number_format((float) $row['total'], 2),
                number_format((float) $row['balance'], 2),
            ];
        }

        return [
            'title'   => 'Outstanding invoices',
            'columns' => ['Invoice', 'Due date', 'Days overdue', 'Customer', 'Email', 'Status', 'Total', 'Balance'],
            'rows'    => $out,
            'summary' => ['Total outstanding' => money($total), 'Invoices' => (string) count($out)],
        ];
    }

    /**
     * @return array{title:string,columns:list<string>,rows:list<list<string>>,summary:array<string,string>}
     */
    private function ordersReport(string $from, string $to, string $status): array
    {
        $rows  = $this->orders->report($from, $to, $status);
        $total = 0.0;
        $out   = [];

        foreach ($rows as $row) {
            $total += (float) $row['total'];
            $out[]  = [
                (string) $row['order_number'],
                format_date((string) $row['created_at'], true),
                (string) $row['customer'],
                (string) $row['email'],
                human_status((string) $row['status']),
                (string) ($row['payment_method'] ?? ''),
                number_format((float) $row['total'], 2),
            ];
        }

        return [
            'title'   => 'Orders',
            'columns' => ['Order', 'Placed', 'Customer', 'Email', 'Status', 'Method', 'Total'],
            'rows'    => $out,
            'summary' => ['Order value' => money($total), 'Orders' => (string) count($out)],
        ];
    }

    /**
     * @return array{title:string,columns:list<string>,rows:list<list<string>>,summary:array<string,string>}
     */
    private function customersReport(string $from, string $to): array
    {
        $rows = $this->db->select(
            'SELECT u.id, u.first_name, u.last_name, u.email, u.company, u.status, u.created_at,
                    p.country,
                    (SELECT COUNT(*) FROM services s WHERE s.user_id = u.id AND s.status = "active") AS active_services,
                    (SELECT COALESCE(SUM(pay.amount - pay.refunded_amount),0) FROM payments pay
                       WHERE pay.user_id = u.id AND pay.status IN ("completed","partially_refunded")) AS lifetime_value
             FROM users u
             LEFT JOIN customer_profiles p ON p.user_id = u.id
             WHERE u.type = "customer" AND u.created_at BETWEEN ? AND ?
             ORDER BY u.created_at DESC',
            [$from . ' 00:00:00', $to . ' 23:59:59']
        );

        $value = 0.0;
        $out   = [];
        foreach ($rows as $row) {
            $value += (float) $row['lifetime_value'];
            $out[]  = [
                trim(((string) $row['first_name']) . ' ' . ((string) $row['last_name'])),
                (string) $row['email'],
                (string) ($row['company'] ?? ''),
                (string) ($row['country'] ?? ''),
                human_status((string) $row['status']),
                (string) (int) $row['active_services'],
                number_format((float) $row['lifetime_value'], 2),
                format_date((string) $row['created_at']),
            ];
        }

        return [
            'title'   => 'Customers',
            'columns' => ['Name', 'Email', 'Company', 'Country', 'Status', 'Active services', 'Lifetime value', 'Registered'],
            'rows'    => $out,
            'summary' => ['New customers' => (string) count($out), 'Lifetime value' => money($value)],
        ];
    }

    /**
     * @return array{title:string,columns:list<string>,rows:list<list<string>>,summary:array<string,string>}
     */
    private function servicesReport(string $from, string $to, string $status): array
    {
        $rows = $this->services->report($status, $from, $to);
        $mrr  = 0.0;
        $out  = [];

        foreach ($rows as $row) {
            if ((string) $row['status'] === 'active') {
                $months = max(1, cycle_months((string) $row['billing_cycle']));
                $mrr   += (float) $row['amount'] / $months;
            }
            $out[] = [
                (string) $row['domain'],
                (string) ($row['product_name'] ?? ''),
                (string) ($row['server_name'] ?? ''),
                (string) $row['customer'],
                human_status((string) $row['status']),
                cycle_label((string) $row['billing_cycle']),
                number_format((float) $row['amount'], 2),
                format_date((string) ($row['registration_date'] ?? '')),
                format_date((string) ($row['next_due_date'] ?? '')),
            ];
        }

        return [
            'title'   => 'Services',
            'columns' => ['Domain', 'Product', 'Server', 'Customer', 'Status', 'Cycle', 'Amount', 'Registered', 'Next due'],
            'rows'    => $out,
            'summary' => [
                'Services'          => (string) count($out),
                'Monthly equivalent' => money(round($mrr, 2)),
            ],
        ];
    }

    /**
     * @param list<string> $statuses
     * @return array{title:string,columns:list<string>,rows:list<list<string>>,summary:array<string,string>}
     */
    private function servicesByStatusReport(array $statuses, string $title): array
    {
        $placeholders = implode(', ', array_fill(0, count($statuses), '?'));
        $rows         = $this->db->select(
            'SELECT s.domain, s.status, s.amount, s.currency, s.suspended_at, s.terminated_at, s.cancelled_at,
                    s.suspend_reason, s.cancellation_reason, s.next_due_date,
                    p.name AS product_name, CONCAT(u.first_name," ",u.last_name) AS customer, u.email
             FROM services s
             LEFT JOIN products p ON p.id = s.product_id
             INNER JOIN users u ON u.id = s.user_id
             WHERE s.status IN (' . $placeholders . ')
             ORDER BY COALESCE(s.terminated_at, s.cancelled_at, s.suspended_at) DESC',
            $statuses
        );

        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                (string) $row['domain'],
                (string) ($row['product_name'] ?? ''),
                (string) $row['customer'],
                (string) $row['email'],
                human_status((string) $row['status']),
                format_date((string) ($row['suspended_at'] ?? $row['terminated_at'] ?? $row['cancelled_at'] ?? ''), true),
                substr((string) ($row['suspend_reason'] ?? $row['cancellation_reason'] ?? ''), 0, 120),
                number_format((float) $row['amount'], 2),
            ];
        }

        return [
            'title'   => $title,
            'columns' => ['Domain', 'Product', 'Customer', 'Email', 'Status', 'Changed at', 'Reason', 'Amount'],
            'rows'    => $out,
            'summary' => ['Services' => (string) count($out)],
        ];
    }

    /**
     * @return array{title:string,columns:list<string>,rows:list<list<string>>,summary:array<string,string>}
     */
    private function failedProvisioningReport(): array
    {
        $rows = $this->db->select(
            'SELECT j.id, j.action, j.status, j.attempts, j.max_attempts, j.last_error, j.updated_at,
                    s.domain, srv.name AS server_name,
                    CONCAT(u.first_name," ",u.last_name) AS customer, u.email
             FROM provisioning_jobs j
             LEFT JOIN services s ON s.id = j.service_id
             LEFT JOIN servers srv ON srv.id = j.server_id
             LEFT JOIN users u ON u.id = s.user_id
             WHERE j.status IN ("failed","retrying")
             ORDER BY j.updated_at DESC'
        );

        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                '#' . (int) $row['id'],
                (string) $row['action'],
                (string) ($row['domain'] ?? ''),
                (string) ($row['server_name'] ?? ''),
                (string) ($row['customer'] ?? ''),
                human_status((string) $row['status']),
                (int) $row['attempts'] . '/' . (int) $row['max_attempts'],
                substr((string) ($row['last_error'] ?? ''), 0, 200),
                format_date((string) $row['updated_at'], true),
            ];
        }

        return [
            'title'   => 'Failed provisioning',
            'columns' => ['Job', 'Action', 'Domain', 'Server', 'Customer', 'Status', 'Attempts', 'Last error', 'Updated'],
            'rows'    => $out,
            'summary' => ['Jobs needing attention' => (string) count($out)],
        ];
    }

    /**
     * @return array{title:string,columns:list<string>,rows:list<list<string>>,summary:array<string,string>}
     */
    private function productSalesReport(string $from, string $to): array
    {
        $rows    = $this->products->salesReport($from, $to);
        $revenue = 0.0;
        $out     = [];

        foreach ($rows as $row) {
            $revenue += (float) $row['revenue'];
            $out[]    = [
                (string) ($row['name'] ?? 'Deleted product'),
                (string) (int) $row['orders'],
                number_format((float) $row['revenue'], 2),
            ];
        }

        return [
            'title'   => 'Product sales',
            'columns' => ['Product', 'Line items sold', 'Revenue'],
            'rows'    => $out,
            'summary' => ['Revenue' => money($revenue), 'Products' => (string) count($out)],
        ];
    }

    /**
     * Excel-compatible CSV (BOM + CRLF) so it opens cleanly in Excel and Sheets.
     *
     * @param list<string>       $columns
     * @param list<list<string>> $rows
     */
    public function toCsv(array $columns, array $rows): string
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return '';
        }

        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, $columns, ',', '"', '\\', "\r\n");
        foreach ($rows as $row) {
            // Neutralise spreadsheet formula injection.
            $safe = array_map(
                static fn (string $cell): string => preg_match('/^[=+\-@\t\r]/', $cell) === 1 ? "'" . $cell : $cell,
                $row
            );
            fputcsv($handle, $safe, ',', '"', '\\', "\r\n");
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /**
     * Dashboard series for the admin charts.
     *
     * @return array{revenue:list<array{d:string,total:float}>,orders:list<array{d:string,c:int,total:float}>,customers:list<array{d:string,c:int}>,services:list<array{d:string,c:int}>,gateways:list<array{gateway:string,c:int,total:float}>}
     */
    public function dashboardCharts(int $days = 30): array
    {
        return [
            'revenue'   => $this->payments->revenueByDay($days),
            'orders'    => $this->orders->ordersByDay($days),
            'customers' => (new \App\Repositories\UserRepository())->signupsByDay($days),
            'services'  => $this->services->createdByDay($days),
            'gateways'  => $this->payments->byGateway(90),
        ];
    }
}
