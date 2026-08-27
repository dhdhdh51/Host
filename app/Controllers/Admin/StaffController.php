<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Response;
use App\Repositories\UserRepository;
use App\Services\AuditLogger;
use App\Services\MailService;

/**
 * Staff accounts, roles and the permission matrix. Super admin only.
 */
final class StaffController extends Controller
{
    public function index(): Response
    {
        $params = $this->listParams();
        $users  = new UserRepository();

        return $this->view('admin/staff/index', [
            'layout'    => 'admin',
            'metaTitle' => 'Staff & permissions',
            'paginator' => $users->paginateStaff($params['page'], $params['perPage'], '/admin/staff'),
            'roles'     => $users->roles(),
            'selfId'    => (int) (Auth::id() ?? 0),
        ]);
    }

    public function store(): Response
    {
        $data = $this->validate([
            'first_name' => 'required|max:60',
            'last_name'  => 'required|max:60',
            'email'      => 'required|email|max:190|unique:users,email',
            'password'   => 'required|password',
            'role_id'    => 'required|integer|exists:roles,id',
        ], ['role_id' => 'Role']);

        $users = new UserRepository();
        $roles = $users->roles();

        $role = null;
        foreach ($roles as $candidate) {
            if ((int) $candidate['id'] === (int) $data['role_id']) {
                $role = $candidate;
                break;
            }
        }
        if ($role === null) {
            return $this->error('Choose a valid role.', '/admin/staff');
        }

        // Only the super-admin role grants the `admin` account type.
        $type = (string) $role['slug'] === 'super-admin' ? 'admin' : 'staff';

        $userId = $users->create([
            'role_id'           => (int) $data['role_id'],
            'type'              => $type,
            'first_name'        => (string) $data['first_name'],
            'last_name'         => (string) $data['last_name'],
            'email'             => strtolower((string) $data['email']),
            'password'          => Auth::hashPassword((string) $data['password']),
            'status'            => 'active',
            'email_verified_at' => gmdate('Y-m-d H:i:s'),
        ]);

        AuditLogger::log(
            'staff.created',
            'configuration',
            sprintf('Staff account created for %s with role %s', (string) $data['email'], (string) $role['name']),
            'user',
            $userId
        );

        if ($this->request->bool('send_welcome')) {
            (new MailService())->sendToCustomer('welcome', $userId, [], 2);
        }

        return $this->success('Staff account created.', '/admin/staff');
    }

    public function update(): Response
    {
        $id    = $this->request->routeInt('id');
        $users = new UserRepository();
        $staff = $users->find($id);

        if ($staff === null || !in_array((string) $staff['type'], ['admin', 'staff'], true)) {
            $this->notFound('That staff account could not be found.');
        }

        $data = $this->validate([
            'first_name' => 'required|max:60',
            'last_name'  => 'required|max:60',
            'email'      => 'required|email|max:190|unique:users,email,' . $id,
            'role_id'    => 'required|integer|exists:roles,id',
            'status'     => 'required|in:active,inactive,suspended',
            'password'   => 'max:200',
        ], ['role_id' => 'Role']);

        $selfId = (int) (Auth::id() ?? 0);

        // Guard rails so an operator cannot lock themselves out.
        if ($id === $selfId && (string) $data['status'] !== 'active') {
            return $this->error('You cannot deactivate your own account.', '/admin/staff');
        }

        $roles = $users->roles();
        $role  = null;
        foreach ($roles as $candidate) {
            if ((int) $candidate['id'] === (int) $data['role_id']) {
                $role = $candidate;
                break;
            }
        }
        if ($role === null) {
            return $this->error('Choose a valid role.', '/admin/staff');
        }

        if ($id === $selfId && (string) $role['slug'] !== 'super-admin') {
            return $this->error('You cannot remove your own super administrator role.', '/admin/staff');
        }

        // Never leave the installation without a super admin.
        if ((string) $staff['type'] === 'admin' && (string) $role['slug'] !== 'super-admin') {
            $remaining = (int) $users->db()->scalar(
                'SELECT COUNT(*) FROM users u INNER JOIN roles r ON r.id = u.role_id
                 WHERE r.slug = "super-admin" AND u.status = "active" AND u.id <> ?',
                [$id]
            );
            if ($remaining === 0) {
                return $this->error('At least one active super administrator must remain.', '/admin/staff');
            }
        }

        $update = [
            'first_name' => (string) $data['first_name'],
            'last_name'  => (string) $data['last_name'],
            'email'      => strtolower((string) $data['email']),
            'role_id'    => (int) $data['role_id'],
            'type'       => (string) $role['slug'] === 'super-admin' ? 'admin' : 'staff',
            'status'     => (string) $data['status'],
        ];

        $password = (string) ($data['password'] ?? '');
        if ($password !== '') {
            if (!\App\Core\Validator::isStrongPassword($password)) {
                return $this->error(
                    'The new password must be at least 10 characters with upper case, lower case, a number and a symbol.',
                    '/admin/staff'
                );
            }
            $update['password'] = Auth::hashPassword($password);
        }

        $users->update($id, $update);

        AuditLogger::log(
            'staff.updated',
            'configuration',
            sprintf(
                'Staff account %s updated (role %s, status %s)%s',
                (string) $data['email'],
                (string) $role['name'],
                (string) $data['status'],
                $password !== '' ? ', password changed' : ''
            ),
            'user',
            $id
        );

        return $this->success('Staff account updated.', '/admin/staff');
    }

    public function editRole(): Response
    {
        $id    = $this->request->routeInt('id');
        $users = new UserRepository();

        $role = null;
        foreach ($users->roles() as $candidate) {
            if ((int) $candidate['id'] === $id) {
                $role = $candidate;
                break;
            }
        }
        if ($role === null) {
            $this->notFound('That role could not be found.');
        }

        $permissions = $users->permissions();
        $grouped     = [];
        foreach ($permissions as $permission) {
            $grouped[(string) $permission['group_name']][] = $permission;
        }

        return $this->view('admin/staff/role', [
            'layout'      => 'admin',
            'metaTitle'   => (string) $role['name'],
            'role'        => $role,
            'grouped'     => $grouped,
            'assigned'    => $users->rolePermissionIds($id),
            'isSuperAdmin' => (string) $role['slug'] === 'super-admin',
        ]);
    }

    public function updateRole(): Response
    {
        $id    = $this->request->routeInt('id');
        $users = new UserRepository();

        $role = null;
        foreach ($users->roles() as $candidate) {
            if ((int) $candidate['id'] === $id) {
                $role = $candidate;
                break;
            }
        }
        if ($role === null) {
            $this->notFound('That role could not be found.');
        }

        // The super admin role is wildcard by definition; editing it would be a
        // footgun with no upside.
        if ((string) $role['slug'] === 'super-admin') {
            return $this->error('The super administrator role always holds every permission and cannot be edited.', '/admin/staff');
        }

        $ids = array_map('intval', $this->request->stringList('permissions'));
        $users->syncRolePermissions($id, $ids);

        AuditLogger::log(
            'role.permissions',
            'configuration',
            sprintf('Permissions for role "%s" set to %d entry(ies)', (string) $role['name'], count($ids)),
            'role',
            $id
        );

        return $this->success('Permissions updated. Staff see the change on their next request.', '/admin/roles/' . $id);
    }
}
