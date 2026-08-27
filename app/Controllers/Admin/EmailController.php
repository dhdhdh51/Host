<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Response;
use App\Repositories\EmailTemplateRepository;
use App\Services\AuditLogger;

final class EmailController extends Controller
{
    public function index(): Response
    {
        $templates = new EmailTemplateRepository();

        $grouped = [];
        foreach ($templates->all() as $template) {
            $grouped[(string) $template['type']][] = $template;
        }

        return $this->view('admin/emails/index', [
            'layout'     => 'admin',
            'metaTitle'  => 'Email templates',
            'grouped'    => $grouped,
            'queueStats' => $templates->queueStats(),
        ]);
    }

    public function edit(): Response
    {
        $id        = $this->request->routeInt('id');
        $templates = new EmailTemplateRepository();
        $template  = $templates->find($id);

        if ($template === null) {
            $this->notFound('That template could not be found.');
        }

        return $this->view('admin/emails/form', [
            'layout'    => 'admin',
            'metaTitle' => (string) $template['name'],
            'template'  => $template,
            'variables' => array_values(array_filter(array_map(
                'trim',
                explode(',', (string) ($template['available_vars'] ?? ''))
            ))),
        ]);
    }

    public function update(): Response
    {
        $id        = $this->request->routeInt('id');
        $templates = new EmailTemplateRepository();
        $template  = $templates->find($id);

        if ($template === null) {
            $this->notFound('That template could not be found.');
        }

        $data = $this->validate([
            'name'    => 'required|max:120',
            'subject' => 'required|max:255',
            'body'    => 'required|max:200000',
        ]);

        $templates->update($id, [
            'name'    => (string) $data['name'],
            'subject' => (string) $data['subject'],
            'body'    => (string) $data['body'],
            'enabled' => $this->request->bool('enabled') ? 1 : 0,
        ]);

        AuditLogger::log(
            'email_template.updated',
            'configuration',
            sprintf('Email template "%s" updated', (string) $template['template_key']),
            'email_template',
            $id
        );

        return $this->success('Template saved.', '/admin/emails/' . $id);
    }

    public function queue(): Response
    {
        $params    = $this->listParams(25);
        $templates = new EmailTemplateRepository();

        return $this->view('admin/emails/queue', [
            'layout'    => 'admin',
            'metaTitle' => 'Mail queue',
            'paginator' => $templates->paginateQueue(
                $params['page'],
                $params['perPage'],
                $params['status'],
                '/admin/emails/queue',
                ['status' => $params['status']]
            ),
            'status'    => $params['status'],
            'stats'     => $templates->queueStats(),
        ]);
    }

    public function retryQueue(): Response
    {
        $count = (new EmailTemplateRepository())->retryFailed();

        AuditLogger::log(
            'email_queue.retried',
            'configuration',
            sprintf('%d failed email(s) requeued', $count),
            'email_queue',
            null
        );

        return $this->success(
            $count > 0
                ? $count . ' failed email(s) requeued. They send on the next queue run.'
                : 'There were no failed emails to requeue.',
            '/admin/emails/queue'
        );
    }
}
