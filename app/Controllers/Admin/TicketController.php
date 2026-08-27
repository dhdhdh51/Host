<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Response;
use App\Core\Session;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLogger;
use App\Services\TicketService;

final class TicketController extends Controller
{
    public function index(): Response
    {
        $params  = $this->listParams();
        $tickets = new TicketRepository();

        $departmentId = (int) $this->request->query('department_id', 0);
        $assignedTo   = (int) $this->request->query('assigned_to', 0);

        return $this->view('admin/tickets/index', [
            'layout'      => 'admin',
            'metaTitle'   => 'Support tickets',
            'paginator'   => $tickets->paginateAdmin(
                $params['page'],
                $params['perPage'],
                $params['search'],
                $params['status'],
                '/admin/tickets',
                [
                    'q'             => $params['search'],
                    'status'        => $params['status'],
                    'department_id' => $departmentId > 0 ? $departmentId : '',
                    'assigned_to'   => $assignedTo > 0 ? $assignedTo : '',
                ],
                $departmentId,
                $assignedTo
            ),
            'search'      => $params['search'],
            'status'      => $params['status'],
            'stats'       => $tickets->stats(),
            'departments' => $tickets->departments(),
            'staff'       => (new UserRepository())->staffForAssignment(),
            'departmentId' => $departmentId,
            'assignedTo'  => $assignedTo,
        ]);
    }

    public function show(): Response
    {
        $id      = $this->request->routeInt('id');
        $tickets = new TicketRepository();
        $ticket  = $tickets->findDetailed($id);

        if ($ticket === null) {
            $this->notFound('That ticket could not be found.');
        }

        return $this->view('admin/tickets/show', [
            'layout'      => 'admin',
            'metaTitle'   => (string) $ticket['ticket_number'],
            'ticket'      => $ticket,
            // Staff see internal notes too.
            'messages'    => $tickets->messages($id, true),
            'staff'       => (new UserRepository())->staffForAssignment(),
            'departments' => $tickets->departments(),
            'canReply'    => Auth::can('tickets.reply'),
        ]);
    }

    public function reply(): Response
    {
        $id   = $this->request->routeInt('id');
        $data = $this->validate(['message' => 'required|min:2|max:20000']);

        $result = (new TicketService())->reply(
            $id,
            (int) (Auth::id() ?? 0),
            (string) $data['message'],
            true,
            $this->request->bool('internal'),
            $this->request->fileList('attachments'),
            $this->request->bool('close_after')
        );

        if (!$result['success']) {
            return $this->error($result['message'], '/admin/tickets/' . $id);
        }

        foreach ($result['warnings'] as $warning) {
            Session::flash('warning', $warning);
        }

        return $this->success($result['message'], '/admin/tickets/' . $id);
    }

    public function assign(): Response
    {
        $id      = $this->request->routeInt('id');
        $staffId = (int) $this->request->post('assigned_to', 0);

        $result = (new TicketService())->assign($id, $staffId > 0 ? $staffId : null);

        return $result['success']
            ? $this->success($result['message'], '/admin/tickets/' . $id)
            : $this->error($result['message'], '/admin/tickets/' . $id);
    }

    public function priority(): Response
    {
        $id     = $this->request->routeInt('id');
        $result = (new TicketService())->setPriority($id, (string) $this->request->post('priority', ''));

        return $result['success']
            ? $this->success($result['message'], '/admin/tickets/' . $id)
            : $this->error($result['message'], '/admin/tickets/' . $id);
    }

    public function close(): Response
    {
        $id     = $this->request->routeInt('id');
        $result = (new TicketService())->close($id, (int) (Auth::id() ?? 0), true);

        return $result['success']
            ? $this->success($result['message'], '/admin/tickets/' . $id)
            : $this->error($result['message'], '/admin/tickets/' . $id);
    }

    /**
     * Staff attachment download. Files live outside the web root and are served
     * only to authenticated staff with the tickets permission.
     */
    public function attachment(): Response
    {
        $id         = $this->request->routeInt('id');
        $attachment = (new TicketRepository())->findAttachment($id);

        if ($attachment === null) {
            $this->notFound('That attachment could not be found.');
        }

        $real = realpath(storage_path('uploads/tickets/' . ltrim((string) $attachment['stored_name'], '/')));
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

    public function departments(): Response
    {
        return $this->view('admin/tickets/departments', [
            'layout'      => 'admin',
            'metaTitle'   => 'Ticket departments',
            'departments' => Database::instance()->select('SELECT * FROM ticket_departments ORDER BY sort_order, name'),
            'staff'       => (new UserRepository())->staffForAssignment(),
        ]);
    }

    public function saveDepartment(): Response
    {
        $data = $this->validate([
            'id'             => 'integer',
            'name'           => 'required|max:80',
            'email'          => 'email|max:190',
            'auto_assign_to' => 'integer',
            'sort_order'     => 'integer',
            'status'         => 'required|in:active,inactive',
        ]);

        $db  = Database::instance();
        $id  = (int) ($data['id'] ?? 0);
        $row = [
            'name'           => (string) $data['name'],
            'email'          => ($data['email'] ?? '') !== '' ? (string) $data['email'] : null,
            'is_public'      => $this->request->bool('is_public') ? 1 : 0,
            'auto_assign_to' => (int) ($data['auto_assign_to'] ?? 0) > 0 ? (int) $data['auto_assign_to'] : null,
            'sort_order'     => max(0, (int) ($data['sort_order'] ?? 0)),
            'status'         => (string) $data['status'],
        ];

        if ($id > 0) {
            $db->update('ticket_departments', $row, 'id = :did', ['did' => $id]);
            AuditLogger::log('department.updated', 'support', 'Department updated: ' . (string) $data['name'], 'department', $id);

            return $this->success('Department updated.', '/admin/departments');
        }

        $newId = $db->insert('ticket_departments', $row);
        AuditLogger::log('department.created', 'support', 'Department created: ' . (string) $data['name'], 'department', $newId);

        return $this->success('Department created.', '/admin/departments');
    }
}
