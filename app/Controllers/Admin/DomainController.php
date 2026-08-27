<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Response;
use App\Core\Validator;
use App\Repositories\DomainRepository;
use App\Repositories\ServiceRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLogger;

final class DomainController extends Controller
{
    public function index(): Response
    {
        $params  = $this->listParams();
        $domains = new DomainRepository();

        return $this->view('admin/domains/index', [
            'layout'    => 'admin',
            'metaTitle' => 'Domains',
            'paginator' => $domains->paginateAdmin(
                $params['page'],
                $params['perPage'],
                $params['search'],
                $params['status'],
                '/admin/domains',
                ['q' => $params['search'], 'status' => $params['status']]
            ),
            'search'    => $params['search'],
            'status'    => $params['status'],
            'customers' => (new UserRepository())->paginateCustomers(1, 200, '', '', '/admin/domains')->items,
            'canManage' => Auth::can('domains.manage'),
        ]);
    }

    public function edit(): Response
    {
        $id      = $this->request->routeInt('id');
        $domains = new DomainRepository();
        $domain  = $domains->findDetailed($id);

        if ($domain === null) {
            $this->notFound('That domain could not be found.');
        }

        return $this->view('admin/domains/form', [
            'layout'    => 'admin',
            'metaTitle' => (string) $domain['domain'],
            'domain'    => $domain,
            'services'  => (new ServiceRepository())->activeForUser((int) $domain['user_id']),
            'canManage' => Auth::can('domains.manage'),
        ]);
    }

    public function store(): Response
    {
        $data = $this->domainInput(0);

        $domains = new DomainRepository();
        if ($domains->exists((string) $data['domain'])) {
            return $this->error('That domain is already recorded.', '/admin/domains');
        }

        $id = $domains->create($this->domainRow($data));

        AuditLogger::log('domain.created', 'domains', sprintf('Domain %s recorded', (string) $data['domain']), 'domain', $id);

        return $this->success('Domain recorded.', '/admin/domains/' . $id);
    }

    public function update(): Response
    {
        $id      = $this->request->routeInt('id');
        $domains = new DomainRepository();

        if ($domains->find($id) === null) {
            $this->notFound('That domain could not be found.');
        }

        $data = $this->domainInput($id);
        if ($domains->exists((string) $data['domain'], $id)) {
            return $this->error('Another record already uses that domain name.', '/admin/domains/' . $id);
        }

        $domains->update($id, $this->domainRow($data));

        AuditLogger::log('domain.updated', 'domains', sprintf('Domain %s updated', (string) $data['domain']), 'domain', $id);

        return $this->success('Domain updated.', '/admin/domains/' . $id);
    }

    public function destroy(): Response
    {
        $id      = $this->request->routeInt('id');
        $domains = new DomainRepository();
        $domain  = $domains->find($id);

        if ($domain === null) {
            $this->notFound('That domain could not be found.');
        }

        $domains->delete($id);
        AuditLogger::log('domain.deleted', 'domains', sprintf('Domain %s removed', (string) $domain['domain']), 'domain', $id);

        return $this->success('Domain record removed. This does not affect the registration itself.', '/admin/domains');
    }

    /**
     * @return array<string,mixed>
     */
    private function domainInput(int $ignoreId): array
    {
        $data = $this->validate([
            'user_id'           => 'required|integer|exists:users,id',
            'domain'            => 'required|domain|max:190',
            'service_id'        => 'integer',
            'registrar'         => 'max:80',
            'registration_date' => 'date',
            'expiry_date'       => 'date',
            'status'            => 'required|in:pending,active,expired,transferred,cancelled',
            'billing_cycle'     => 'in:annually,biennially',
            'amount'            => 'decimal',
            'nameserver1'       => 'max:190',
            'nameserver2'       => 'max:190',
            'nameserver3'       => 'max:190',
            'nameserver4'       => 'max:190',
            'notes'             => 'max:5000',
        ], ['user_id' => 'Customer']);

        $data['domain'] = strtolower((string) $data['domain']);

        foreach (['nameserver1', 'nameserver2', 'nameserver3', 'nameserver4'] as $field) {
            $value = strtolower(trim((string) ($data[$field] ?? '')));
            if ($value !== '' && !Validator::isDomain($value)) {
                throw new \App\Core\Exceptions\ValidationException([$field => 'That nameserver hostname is not valid.']);
            }
        }

        return $data;
    }

    /**
     * @param  array<string,mixed> $data
     * @return array<string,mixed>
     */
    private function domainRow(array $data): array
    {
        return [
            'user_id'           => (int) $data['user_id'],
            'domain'            => (string) $data['domain'],
            'service_id'        => (int) ($data['service_id'] ?? 0) > 0 ? (int) $data['service_id'] : null,
            'registrar'         => ($data['registrar'] ?? '') !== '' ? (string) $data['registrar'] : 'manual',
            'registration_date' => ($data['registration_date'] ?? '') !== '' ? gmdate('Y-m-d', strtotime((string) $data['registration_date']) ?: time()) : null,
            'expiry_date'       => ($data['expiry_date'] ?? '') !== '' ? gmdate('Y-m-d', strtotime((string) $data['expiry_date']) ?: time()) : null,
            'status'            => (string) $data['status'],
            'auto_renew'        => $this->request->bool('auto_renew') ? 1 : 0,
            'billing_cycle'     => ($data['billing_cycle'] ?? '') !== '' ? (string) $data['billing_cycle'] : 'annually',
            'amount'            => number_format(round((float) ($data['amount'] ?? 0), 2), 2, '.', ''),
            'nameserver1'       => ($data['nameserver1'] ?? '') !== '' ? strtolower((string) $data['nameserver1']) : null,
            'nameserver2'       => ($data['nameserver2'] ?? '') !== '' ? strtolower((string) $data['nameserver2']) : null,
            'nameserver3'       => ($data['nameserver3'] ?? '') !== '' ? strtolower((string) $data['nameserver3']) : null,
            'nameserver4'       => ($data['nameserver4'] ?? '') !== '' ? strtolower((string) $data['nameserver4']) : null,
            'notes'             => ($data['notes'] ?? '') !== '' ? (string) $data['notes'] : null,
        ];
    }
}
