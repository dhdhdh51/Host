<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Response;
use App\Repositories\PaymentRepository;
use App\Services\AuditLogger;
use App\Services\ReportService;

final class ReportController extends Controller
{
    public function index(): Response
    {
        [$report, $from, $to, $filter] = $this->params();

        $service = new ReportService();
        $result  = $service->build($report, $from, $to, $filter);

        return $this->view('admin/reports/index', [
            'layout'     => 'admin',
            'metaTitle'  => 'Reports',
            'reports'    => ReportService::available(),
            'report'     => $report,
            'from'       => $from,
            'to'         => $to,
            'filter'     => $filter,
            'result'     => $result,
            'gateways'   => (new PaymentRepository())->distinctGateways(),
            'exportUrl'  => '/admin/reports/export?' . http_build_query([
                'report' => $report,
                'from'   => $from,
                'to'     => $to,
                'filter' => $filter,
            ]),
        ]);
    }

    public function export(): Response
    {
        [$report, $from, $to, $filter] = $this->params();

        $service = new ReportService();
        $result  = $service->build($report, $from, $to, $filter);
        $csv     = $service->toCsv($result['columns'], $result['rows']);

        AuditLogger::log(
            'report.exported',
            'reporting',
            sprintf('Exported the %s report for %s to %s (%d rows)', $report, $from, $to, count($result['rows'])),
            'report',
            null
        );

        return Response::download(
            $csv,
            sprintf('%s-%s-to-%s.csv', $report, $from, $to),
            'text/csv; charset=UTF-8'
        );
    }

    /**
     * @return array{0:string,1:string,2:string,3:string}
     */
    private function params(): array
    {
        $report = (string) $this->request->query('report', 'revenue');
        if (!array_key_exists($report, ReportService::available())) {
            $report = 'revenue';
        }

        $to   = $this->normaliseDate((string) $this->request->query('to', ''), gmdate('Y-m-d'));
        $from = $this->normaliseDate(
            (string) $this->request->query('from', ''),
            gmdate('Y-m-d', strtotime('-29 days') ?: time())
        );

        // Guard against an inverted range producing an empty report silently.
        if (strtotime($from) > strtotime($to)) {
            [$from, $to] = [$to, $from];
        }

        $filter = substr(trim((string) $this->request->query('filter', '')), 0, 40);

        return [$report, $from, $to, $filter];
    }

    private function normaliseDate(string $value, string $fallback): string
    {
        $value = trim($value);
        if ($value === '') {
            return $fallback;
        }
        $timestamp = strtotime($value);

        return $timestamp === false ? $fallback : gmdate('Y-m-d', $timestamp);
    }
}
