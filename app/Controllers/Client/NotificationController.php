<?php

declare(strict_types=1);

namespace App\Controllers\Client;

use App\Core\Controller;
use App\Core\Response;
use App\Repositories\NotificationRepository;

final class NotificationController extends Controller
{
    public function index(): Response
    {
        $userId = $this->requireCustomer();
        $params = $this->listParams(25);

        $paginator = (new NotificationRepository())->paginateForUser(
            $userId,
            $params['page'],
            $params['perPage'],
            '/client/notifications'
        );

        return $this->view('client/notifications', [
            'layout'    => 'client',
            'metaTitle' => 'Notifications',
            'paginator' => $paginator,
        ]);
    }

    public function markRead(): Response
    {
        $userId = $this->requireCustomer();
        $id     = $this->request->routeInt('id');

        (new NotificationRepository())->markRead($id, $userId);

        if ($this->request->isAjax()) {
            return $this->json(['success' => true]);
        }

        return $this->back('/client/notifications');
    }

    public function markAllRead(): Response
    {
        $userId = $this->requireCustomer();
        $count  = (new NotificationRepository())->markAllRead($userId);

        if ($this->request->isAjax()) {
            return $this->json(['success' => true, 'marked' => $count]);
        }

        return $this->success($count > 0 ? 'All notifications marked as read.' : 'Nothing to mark.', '/client/notifications');
    }
}
