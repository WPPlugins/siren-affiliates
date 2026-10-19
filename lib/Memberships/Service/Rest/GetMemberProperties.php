<?php

namespace Siren\Memberships\Service\Rest;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Memberships\Core\Datastores\Membership\Interfaces\MembershipDatastore;
use Siren\Memberships\Core\Interfaces\AdminAuthMiddleware;
use Siren\Memberships\Service\Services\MembershipPropertyService;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\Users\Core\Interfaces\SessionAuthMiddleware;
use Siren\Users\Service\Providers\AuthServiceConfigurationProvider;

/**
 * Returns the properties a member may access within the admin's org.
 *
 * GET /auth/members/{userId}/properties
 *
 * `propertyIds: null` means unrestricted (every property in the org); a list
 * means the member is restricted to exactly those. The org is taken from the
 * session, and the membership is resolved by (userId, org), so an admin can
 * only ever inspect their own org's members. Admin-only.
 */
class GetMemberProperties implements Controller, HasMiddleware, HasInterceptors
{
    use WithEndpointBase;

    protected Response $response;
    protected MembershipDatastore $memberships;
    protected MembershipPropertyService $grants;
    protected TenantContextProvider $tenantContext;
    protected LoggerStrategy $logger;
    protected SessionAuthMiddleware $jwtAuth;
    protected AdminAuthMiddleware $requiresAdmin;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;

    public function __construct(
        Response                         $response,
        AuthServiceConfigurationProvider $config,
        MembershipDatastore              $memberships,
        MembershipPropertyService        $grants,
        TenantContextProvider            $tenantContext,
        LoggerStrategy                   $logger,
        SessionAuthMiddleware            $jwtAuth,
        AdminAuthMiddleware              $requiresAdmin,
        ResponseNormalizerInterceptor    $responseNormalizerInterceptor
    ) {
        $this->endpointBaseConfigProvider = $config;
        $this->response = $response;
        $this->memberships = $memberships;
        $this->grants = $grants;
        $this->tenantContext = $tenantContext;
        $this->logger = $logger;
        $this->jwtAuth = $jwtAuth;
        $this->requiresAdmin = $requiresAdmin;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
    }

    public function getMiddleware(Request $request): array
    {
        return [$this->jwtAuth, $this->requiresAdmin];
    }

    public function getResponse(Request $request): Response
    {
        $userId = (int) $request->getParam('userId');

        try {
            $membership = $this->memberships->getByUserAndOrg($userId, $this->tenantContext->getOrgId());
        } catch (RecordNotFoundException $e) {
            $this->response->setError('No such member in this organization.', 404);
            return $this->response;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong.', 500);
            return $this->response;
        }

        try {
            $propertyIds = $this->grants->accessibleFor($membership->getId());
            $this->response->setJson(['propertyIds' => $propertyIds])->setStatus(200);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong.', 500);
        }

        return $this->response;
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    protected function getEndpointTail(): string
    {
        return '/members/{userId}/properties';
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor];
    }
}
