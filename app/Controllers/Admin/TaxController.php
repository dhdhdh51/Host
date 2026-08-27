<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Response;
use App\Repositories\TaxRepository;
use App\Services\AuditLogger;
use App\Services\SettingService;
use App\Services\TaxService;

final class TaxController extends Controller
{
    public function index(): Response
    {
        // A worked example makes it obvious what the configured rules do.
        $preview = (new TaxService())->calculate(
            1000.00,
            ['country' => (string) SettingService::get('tax.default_country', ''), 'state' => ''],
            true
        );

        return $this->view('admin/taxes/index', [
            'layout'    => 'admin',
            'metaTitle' => 'Tax rules',
            'rules'     => (new TaxRepository())->all(),
            'enabled'   => (bool) SettingService::get('tax.enabled', true),
            'preview'   => $preview,
        ]);
    }

    public function save(): Response
    {
        $data = $this->validate([
            'id'       => 'integer',
            'name'     => 'required|max:80',
            'rate'     => 'required|decimal|min:0|max:100',
            'country'  => 'max:2',
            'state'    => 'max:90',
            'priority' => 'integer|min:1|max:99',
            'status'   => 'required|in:active,inactive',
        ], ['rate' => 'Tax rate']);

        $taxes = new TaxRepository();
        $id    = (int) ($data['id'] ?? 0);

        $row = [
            'name'      => (string) $data['name'],
            'rate'      => number_format(round((float) $data['rate'], 3), 3, '.', ''),
            'country'   => ($data['country'] ?? '') !== '' ? strtoupper((string) $data['country']) : null,
            'state'     => ($data['state'] ?? '') !== '' ? (string) $data['state'] : null,
            'priority'  => max(1, (int) ($data['priority'] ?? 1)),
            'inclusive' => $this->request->bool('inclusive') ? 1 : 0,
            'compound'  => $this->request->bool('compound') ? 1 : 0,
            'status'    => (string) $data['status'],
        ];

        if ($id > 0) {
            if ($taxes->find($id) === null) {
                $this->notFound('That tax rule could not be found.');
            }
            $taxes->update($id, $row);
            AuditLogger::log(
                'tax.updated',
                'billing',
                sprintf('Tax rule "%s" updated to %s%%', (string) $data['name'], (string) $data['rate']),
                'tax_rule',
                $id
            );

            return $this->success('Tax rule updated.', '/admin/taxes');
        }

        $newId = $taxes->create($row);
        AuditLogger::log(
            'tax.created',
            'billing',
            sprintf('Tax rule "%s" created at %s%%', (string) $data['name'], (string) $data['rate']),
            'tax_rule',
            $newId
        );

        return $this->success('Tax rule created.', '/admin/taxes');
    }

    public function destroy(): Response
    {
        $id    = $this->request->routeInt('id');
        $taxes = new TaxRepository();
        $rule  = $taxes->find($id);

        if ($rule === null) {
            $this->notFound('That tax rule could not be found.');
        }

        $taxes->delete($id);
        AuditLogger::log('tax.deleted', 'billing', sprintf('Tax rule "%s" deleted', (string) $rule['name']), 'tax_rule', $id);

        return $this->success('Tax rule deleted. Existing invoices keep the tax they were issued with.', '/admin/taxes');
    }
}
