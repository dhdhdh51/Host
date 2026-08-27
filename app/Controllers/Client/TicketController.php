<?php

declare(strict_types=1);

namespace App\Controllers\Client;

use App\Core\Controller;
use App\Core\RateLimiter;
use App\Core\Response;
use App\Core\Session;
use App\Repositories\ServiceRepository;
use App\Repositories\TicketRepository;
use App\Services\SettingService;
use App\Services\TicketService;

final class TicketController extends Controller
{
    public function index(): Response
    {
        $userId = $this->requireCustomer();
        $params = $this->listParams();

        $paginator = (new TicketRepository())->paginateForUser(
            $userId,
            $params['page'],
            $params['perPage'],
            $params['status'],
            '/client/tickets',
            ['status' => $params['status']]
        );

        return $this->view('client/tickets', [
            'layout'    => 'client',
            'metaTitle' => 'Support tickets',
            'paginator' => $paginator,
            'status'    => $params['status'],
        ]);
    }

    public function create(): Response
    {
        $userId = $this->requireCustomer();

        return $this->view('client/ticket-new', [
            'layout'      => 'client',
            'metaTitle'   => 'Open a ticket',
            'departments' => (new TicketRepository())->departments(true),
            'services'    => (new ServiceRepository())->activeForUser($userId),
            'attachments' => (bool) SettingService::get('support.attachments_enabled', true),
            'maxFiles'    => (int) SettingService::get('support.max_attachments', 3),
            'maxMb'       => (int) SettingService::get('security.max_upload_mb', 5),
            'allowedExt'  => (string) SettingService::get('security.allowed_upload_ext', 'png,jpg,pdf'),
        ]);
    }

    public function store(): Response
    {
        $userId = $this->requireCustomer();

        $data = $this->validate([
            'subject'       => 'required|max:190',
            'message'       => 'required|min:10|max:20000',
            'department_id' => 'required|integer',
            'priority'      => 'required|in:low,medium,high,urgent',
            'service_id'    => 'integer',
        ]);

        if (!RateLimiter::attempt('ticket:' . $userId, 10, 3600)) {
            return $this->error('You have opened several tickets recently. Please reply on an existing ticket instead.', '/client/tickets');
        }

        $result = (new TicketService())->create(
            $userId,
            (string) $data['subject'],
            (string) $data['message'],
            (int) $data['department_id'],
            (string) $data['priority'],
            isset($data['service_id']) ? (int) $data['service_id'] : null,
            $this->request->fileList('attachments')
        );

        if (!$result['success']) {
            return $this->error($result['message'], '/client/tickets/new');
        }

        foreach ($result['warnings'] as $warning) {
            Session::flash('warning', $warning);
        }

        return $this->success($result['message'], '/client/tickets/' . $result['ticket_id']);
    }

    public function show(): Response
    {
        $userId = $this->requireCustomer();
        $id     = $this->request->routeInt('id');
        $repo   = new TicketRepository();
        $ticket = $repo->findForUser($id, $userId);

        if ($ticket === null) {
            $this->notFound('That ticket could not be found.');
        }

        return $this->view('client/ticket', [
            'layout'      => 'client',
            'metaTitle'   => (string) $ticket['ticket_number'],
            'ticket'      => $ticket,
            // Internal staff notes are excluded for customers.
            'messages'    => $repo->messages($id, false),
            'attachments' => (bool) SettingService::get('support.attachments_enabled', true),
            'maxFiles'    => (int) SettingService::get('support.max_attachments', 3),
        ]);
    }

    public function reply(): Response
    {
        $userId = $this->requireCustomer();
        $id     = $this->request->routeInt('id');

        $data = $this->validate(['message' => 'required|min:2|max:20000']);

        $result = (new TicketService())->reply(
            $id,
            $userId,
            (string) $data['message'],
            false,
            false,
            $this->request->fileList('attachments')
        );

        if (!$result['success']) {
            return $this->error($result['message'], '/client/tickets');
        }

        foreach ($result['warnings'] as $warning) {
            Session::flash('warning', $warning);
        }

        return $this->success($result['message'], '/client/tickets/' . $id);
    }

    public function close(): Response
    {
        $userId = $this->requireCustomer();
        $id     = $this->request->routeInt('id');

        $result = (new TicketService())->close($id, $userId, false);

        return $result['success']
            ? $this->success($result['message'], '/client/tickets/' . $id)
            : $this->error($result['message'], '/client/tickets/' . $id);
    }

    /**
     * Serves an attachment. Files live outside the web root and ownership is
     * checked before a single byte is sent.
     */
    public function attachment(): Response
    {
        $userId     = $this->requireCustomer();
        $id         = $this->request->routeInt('id');
        $attachment = (new TicketRepository())->findAttachment($id);

        if ($attachment === null || (int) $attachment['user_id'] !== $userId) {
            $this->notFound('That attachment could not be found.');
        }

        $path = storage_path('uploads/tickets/' . ltrim((string) $attachment['stored_name'], '/'));
        // Second line of defence against traversal in a stored value.
        $real = realpath($path);
        $base = realpath(storage_path('uploads/tickets'));
        if ($real === false || $base === false || !str_starts_with($real, $base)) {
            $this->notFound('That attachment could not be found.');
        }

        $content = @file_get_contents($real);
        if ($content === false) {
            $this->notFound('That attachment could not be read.');
        }

        return Response::download($content, (string) $attachment['filename'], (string) $attachment['mime_type']);
    }
}
