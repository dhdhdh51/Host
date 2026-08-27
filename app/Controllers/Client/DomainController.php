<?php

declare(strict_types=1);

namespace App\Controllers\Client;

use App\Core\Controller;
use App\Core\Response;
use App\Core\Validator;
use App\Repositories\DomainRepository;
use App\Services\AuditLogger;
use Modules\Domain\ManualRegistrar;

final class DomainController extends Controller
{
    public function index(): Response
    {
        $userId = $this->requireCustomer();
        $params = $this->listParams();

        $paginator = (new DomainRepository())->paginateForUser(
            $userId,
            $params['page'],
            $params['perPage'],
            '/client/domains'
        );

        return $this->view('client/domains', [
            'layout'      => 'client',
            'metaTitle'   => 'Domains',
            'paginator'   => $paginator,
            'suggestedNs' => ManualRegistrar::suggestedNameservers(),
        ]);
    }

    /**
     * Records the nameservers a customer wants. Registration is manually managed
     * in this release, so the values are stored and staff are informed rather
     * than the app pretending to have pushed them to a registrar.
     */
    public function updateNameservers(): Response
    {
        $userId = $this->requireCustomer();
        $id     = $this->request->routeInt('id');
        $repo   = new DomainRepository();
        $domain = $repo->findForUser($id, $userId);

        if ($domain === null) {
            $this->notFound('That domain could not be found.');
        }

        $nameservers = [];
        foreach (['nameserver1', 'nameserver2', 'nameserver3', 'nameserver4'] as $field) {
            $value = strtolower(trim((string) $this->request->post($field, '')));
            if ($value === '') {
                $nameservers[$field] = null;
                continue;
            }
            if (!Validator::isDomain($value)) {
                return $this->error('“' . $value . '” is not a valid nameserver hostname.', '/client/domains');
            }
            $nameservers[$field] = $value;
        }

        if ($nameservers['nameserver1'] === null || $nameservers['nameserver2'] === null) {
            return $this->error('At least two nameservers are required.', '/client/domains');
        }

        $repo->update($id, $nameservers);

        $registrar = new ManualRegistrar();
        $result    = $registrar->updateNameservers((string) $domain['domain'], array_values(array_filter($nameservers)));

        AuditLogger::log(
            'domain.nameservers',
            'domains',
            sprintf('Nameservers recorded for %s', (string) $domain['domain']),
            'domain',
            $id,
            $userId
        );

        return $this->success(
            'Nameservers saved. ' . $result['message'],
            '/client/domains'
        );
    }
}
