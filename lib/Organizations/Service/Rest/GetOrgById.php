<?php

namespace Siren\Organizations\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Organizations\Core\Datastores\Org\Interfaces\OrgDatastore;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\Organizations\Core\Models\Adapters\OrgAdapter;
use Siren\Organizations\Core\Models\Org;
use Siren\Organizations\Service\Providers\OrgsServiceConfigurationProvider;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * GET /orgs/{id}
 *
 * Returns an organization's details. The org datastore CANNOT be tenant-scoped —
 * orgs are the tenant root, so it holds every org — which means a "can read Org"
 * RBAC check alone would let any authenticated user read any org's name/slug/status
 * by guessing ids. The requested id is therefore checked against the session's own
 * org: a member can only read the org they are currently authenticated into, and a
 * request for any other id is indistinguishable from a missing record (404). To view
 * a different org you belong to, switch into it (which re-scopes the session).
 */
class GetOrgById implements Controller, HasMiddleware, HasInterceptors
{
    use WithEndpointBase;
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected Response $response;
    protected OrgDatastore $orgs;
    protected OrgAdapter $adapter;
    protected TenantContextProvider $tenantContext;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        OrgsServiceConfigurationProvider $config,
        Response                          $response,
        OrgDatastore                     $orgDatastore,
        OrgAdapter                       $adapter,
        TenantContextProvider             $tenantContext,
        AuthPolicyEvaluatorService        $authPolicyEvaluatorService,
        CurrentContextResolverStrategy    $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    ) {
        $this->endpointBaseConfigProvider = $config;
        $this->response = $response;
        $this->orgs = $orgDatastore;
        $this->adapter = $adapter;
        $this->tenantContext = $tenantContext;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Org::class),
        ];
    }

    public function getResponse(Request $request): Response
    {
        $requestedId = (int) $request->getParam('id');

        // Only the caller's own (currently-authenticated) org is readable here.
        // Any other id — including another org the caller doesn't belong to — is
        // treated as not found, so org existence can't be probed across tenants.
        // Auth middleware runs first and establishes the session's org, so the
        // tenant context is always set by the time this executes.
        if ($requestedId !== $this->tenantContext->getOrgId()) {
            $this->response->setError('Organization not found', 404);
            return $this->response;
        }

        try {
            $org = $this->orgs->find($requestedId);
            $this->response->setJson($this->adapter->toArray($org))->setStatus(200);
        } catch (RecordNotFoundException $e) {
            $this->response->setError('Organization not found', 404);
        } catch (DatastoreErrorException $e) {
            $this->response->setError('Failed to fetch org', 500);
        }

        return $this->response;
    }

    public function getMethod(): string
    {
        return Method::Get;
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
