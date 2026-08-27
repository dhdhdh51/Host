<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Response;
use App\Repositories\InvoiceRepository;
use App\Repositories\LogRepository;
use App\Repositories\OrderRepository;
use App\Repositories\ProvisioningRepository;
use App\Repositories\ServerRepository;
use App\Repositories\ServiceRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\ReportService;

final class DashboardController extends Controller
{
    public function index(): Response
    {
        $servers = new ServerRepository();
        $logs    = new LogRepository();

        $serverRows = $servers->all();
        $activeServers = 0;
        foreach ($serverRows as $server) {
            if ((string) $server['status'] === 'active') {
                $activeServers++;
            }
        }

        $invoiceStats = (new InvoiceRepository())->stats();
        $growth       = $this->growth(
            (float) $invoiceStats['revenue_this_month'],
            (float) $invoiceStats['revenue_last_month']
        );

        return $this->view('admin/dashboard', [
            'layout'      => 'admin',
            'metaTitle'   => 'Dashboard',
            'customers'   => (new UserRepository())->stats(),
            'services'    => (new ServiceRepository())->stats(),
            'orders'      => (new OrderRepository())->stats(),
            'invoices'    => $invoiceStats,
            'tickets'     => (new TicketRepository())->stats(),
            'provisioning' => (new ProvisioningRepository())->stats(),
            'servers'     => $serverRows,
            'activeServers' => $activeServers,
            'growth'      => $growth,
            'charts'      => (new ReportService())->dashboardCharts(30),
            'activity'    => Auth::can('logs.view') ? $logs->recentActivity(8) : [],
            'apiFailures' => Auth::can('logs.view') ? $logs->recentApiFailures(5) : [],
            'lastCron'    => $logs->lastCronRuns(),
        ]);
    }

    /**
     * @return array{percent:float,direction:string}
     */
    private function growth(float $current, float $previous): array
    {
        if ($previous <= 0.0) {
            return ['percent' => $current > 0 ? 100.0 : 0.0, 'direction' => $current > 0 ? 'up' : 'flat'];
        }

        $change = (($current - $previous) / $previous) * 100;

        return [
            'percent'   => round(abs($change), 1),
            'direction' => $change > 0.5 ? 'up' : ($change < -0.5 ? 'down' : 'flat'),
        ];
    }
}
