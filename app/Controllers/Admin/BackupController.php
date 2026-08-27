<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Response;
use App\Services\BackupService;

final class BackupController extends Controller
{
    public function index(): Response
    {
        $backups = new BackupService();

        return $this->view('admin/backups/index', [
            'layout'    => 'admin',
            'metaTitle' => 'Database backups',
            'backups'   => $backups->listBackups(),
            'service'   => $backups,
            'writable'  => is_dir(storage_path('backups')) && is_writable(storage_path('backups')),
        ]);
    }

    public function create(): Response
    {
        // A dump of a large database can take a while.
        @set_time_limit(600);

        $result = (new BackupService())->create((int) (Auth::id() ?? 0));

        return $result['success']
            ? $this->success($result['message'], '/admin/backups')
            : $this->error($result['message'], '/admin/backups');
    }

    public function download(): Response
    {
        $id      = $this->request->routeInt('id');
        $backups = new BackupService();
        $file    = $backups->pathFor($id);

        if ($file === null) {
            $this->notFound('That backup file is no longer available on disk.');
        }

        $content = @file_get_contents($file['path']);
        if ($content === false) {
            return $this->error('The backup file could not be read.', '/admin/backups');
        }

        \App\Services\AuditLogger::log(
            'backup.downloaded',
            'maintenance',
            'Backup ' . $file['filename'] . ' downloaded',
            'backup',
            $id
        );

        return Response::download($content, $file['filename'], 'application/sql');
    }

    public function destroy(): Response
    {
        $id     = $this->request->routeInt('id');
        $result = (new BackupService())->delete($id, (int) (Auth::id() ?? 0));

        return $result['success']
            ? $this->success($result['message'], '/admin/backups')
            : $this->error($result['message'], '/admin/backups');
    }
}
