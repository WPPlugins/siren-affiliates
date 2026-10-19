<?php

namespace Siren\Organizations\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Organizations\Core\Datastores\Org\Interfaces\OrgDatastore;
use Siren\Organizations\Core\Events\OrgUpdated;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\Organizations\Core\Models\Adapters\OrgAdapter;
use Siren\Organizations\Core\Models\Org;
use Siren\Organizations\Service\Providers\OrgsServiceConfigurationProvider;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

class UpdateOrg implements Controller, HasMiddleware, HasInterceptors
{
    use WithEndpointBase;
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected Response $response;
    protected OrgDatastore $orgs;
    protected OrgAdapter $adapter;
    protected EventStrategy $event;
    protected TenantContextProvider $tenantContext;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        OrgsServiceConfigurationProvider $config,
        Response                          $response,
        OrgDatastore                     $orgDatastore,
        OrgAdapter                       $adapter,
        EventStrategy                     $event,
        AuthPolicyEvaluatorService        $authPolicyEvaluatorService,
        CurrentContextResolverStrategy    $currentContextResolverStrategy,
        TenantContextProvider             $tenantContext,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    ) {
        $this->endpointBaseConfigProvider = $config;
        $this->response = $response;
        $this->orgs = $orgDatastore;
        $this->adapter = $adapter;
        $this->event = $event;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->tenantContext = $tenantContext;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Update, Org::class),
        ];
    }

    public function getResponse(Request $request): Response
    {
        $id = (int) $request->getParam('id');

        // Only the caller's own org can be changed here. Any other id is
        // answered as not found, the same way GetOrgById answers it, so an
        // admin of one org can neither edit nor probe another. The auth
        // middleware runs first and sets the session's org.
        if ($id !== $this->tenantContext->getOrgId()) {
            $this->response->setError('Organization not found', 404);
            return $this->response;
        }

        try {
            $attributes = array_filter([
                'name' => $request->getParam('name'),
                'slug' => $request->getParam('slug'),
                'status' => $request->getParam('status'),
            ], fn($v) => $v !== null);

            $this->orgs->update($id, $attributes);
            $org = $this->orgs->find($id);

            // The datastore contract types the found model as the base
            // DataModel. Anything other than an Org is a datastore failure,
            // which the catch below maps to a 500.
            if (!$org instanceof Org) {
                throw new DatastoreErrorException('Updated org has an unexpected shape.');
            }

            $this->event->broadcast(new OrgUpdated($org));
            $this->response->setJson($this->adapter->toArray($org))->setStatus(200);
        } catch (RecordNotFoundException $e) {
            $this->response->setError('Organization not found', 404);
        } catch (DatastoreErrorException $e) {
            $this->response->setError('Failed to update site', 500);
        }

        return $this->response;
    }

    public function getMethod(): string
    {
        return Method::Put;
    }

    protected function getEndpointTail(): string
    {
        return '/{id}';
    }
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
