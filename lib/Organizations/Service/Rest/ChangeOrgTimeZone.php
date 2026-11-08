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
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Memberships\Core\Interfaces\AdminAuthMiddleware;
use Siren\Organizations\Core\Exceptions\InvalidOrgTimeZoneException;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\Organizations\Core\Models\Adapters\OrgAdapter;
use Siren\Organizations\Core\Models\Org;
use Siren\Organizations\Service\Providers\OrgsServiceConfigurationProvider;
use Siren\Organizations\Service\Services\OrgTimeZoneChanger;

/**
 * PUT /orgs/{id}/time-zone  { timeZone }
 *
 * Sets the zone the caller's own organization reads its days in. Org admins
 * only, as with a rename: the grant check refuses anyone who can't update an Org,
 * and {@see AdminAuthMiddleware} refuses any caller that isn't an admin's own
 * session. A name that isn't an IANA zone gets a 400.
 *
 * @see OrgTimeZoneChanger
 */
class ChangeOrgTimeZone implements Controller, HasMiddleware
{
    use WithEndpointBase;
    use CanCreateAuthMiddlewareFromCurrentContext;

    public function __construct(
        OrgsServiceConfigurationProvider $config,
        protected Response $response,
        protected OrgAdapter $adapter,
        protected OrgTimeZoneChanger $changer,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolverStrategy,
        protected AdminAuthMiddleware $requiresAdmin,
        protected TenantContextProvider $tenantContext,
        protected LoggerStrategy $logger
    ) {
        $this->endpointBaseConfigProvider = $config;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolverStrategy;
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Update, Org::class),
            $this->requiresAdmin,
        ];
    }

    public function getResponse(Request $request): Response
    {
        $id = (int) $request->getParam('id');

        // Only the caller's own org. Any other id is answered as not found, so
        // an admin of one org can neither edit nor probe another.
        if ($id !== $this->tenantContext->getOrgId()) {
            return $this->response->setError('Organization not found', 404);
        }

        try {
            return $this->response->setJson($this->adapter->toArray($this->changer->change($id, $request->getParam('timeZone'))))->setStatus(200);
        } catch (InvalidOrgTimeZoneException $e) {
            return $this->response->setError($e->getMessage(), 400);
        } catch (RecordNotFoundException $e) {
            return $this->response->setError('Organization not found', 404);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return $this->response->setError('Failed to update the organization', 500);
        }
    }

    public function getMethod(): string
    {
        return Method::Put;
    }

    protected function getEndpointTail(): string
    {
        return '/{id}/time-zone';
    }
}
