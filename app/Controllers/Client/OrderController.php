<?php

declare(strict_types=1);

namespace App\Controllers\Client;

use App\Core\Controller;
use App\Core\Response;
use App\Repositories\OrderRepository;

final class OrderController extends Controller
{
    public function index(): Response
    {
        $userId = $this->requireCustomer();
        $params = $this->listParams();

        $paginator = (new OrderRepository())->paginateForUser(
            $userId,
            $params['page'],
            $params['perPage'],
            '/client/orders'
        );

        return $this->view('client/orders', [
            'layout'    => 'client',
            'metaTitle' => 'Orders',
            'paginator' => $paginator,
        ]);
    }

    public function show(): Response
    {
        $userId = $this->requireCustomer();
        $id     = $this->request->routeInt('id');
        $repo   = new OrderRepository();
        $order  = $repo->findForUser($id, $userId);

        if ($order === null) {
            $this->notFound('That order could not be found.');
        }

        return $this->view('client/order', [
            'layout'    => 'client',
            'metaTitle' => 'Order ' . (string) $order['order_number'],
            'order'     => $order,
            'items'     => $repo->items($id),
            'invoice'   => $repo->invoiceFor($id),
        ]);
    }
}
