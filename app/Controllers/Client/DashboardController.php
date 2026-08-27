<?php

declare(strict_types=1);

namespace App\Controllers\Client;

use App\Core\Controller;
use App\Core\Response;
use App\Repositories\InvoiceRepository;
use App\Repositories\NotificationRepository;
use App\Repositories\OrderRepository;
use App\Repositories\PaymentRepository;
use App\Repositories\ServiceRepository;
use App\Repositories\TicketRepository;
use App\Services\SettingService;

final class DashboardController extends Controller
{
    public function index(): Response
    {
        $userId   = $this->requireCustomer();
        $services = new ServiceRepository();

        return $this->view('client/dashboard', [
            'layout'        => 'client',
            'metaTitle'     => 'Dashboard',
            'stats'         => $services->customerDashboardStats($userId),
            'recentServices' => $services->recentForUser($userId, 5),
            'renewals'      => $services->upcomingRenewalsForUser($userId, 45),
            'unpaid'        => (new InvoiceRepository())->unpaidForUser($userId),
            'recentInvoices' => (new InvoiceRepository())->recentForUser($userId, 5),
            'recentOrders'  => (new OrderRepository())->recentForUser($userId, 5),
            'transactions'  => (new PaymentRepository())->recentForUser($userId, 5),
            'tickets'       => (new TicketRepository())->recentForUser($userId, 5),
            'notifications' => (new NotificationRepository())->latestForUser($userId, 6),
            'notice'        => (string) SettingService::get('general.client_panel_notice', ''),
        ]);
    }
}
