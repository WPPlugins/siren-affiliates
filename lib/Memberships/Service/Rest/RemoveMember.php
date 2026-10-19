<?php

namespace Siren\Memberships\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentUserResolverStrategy;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Memberships\Service\Exceptions\LastAdminException;
use Siren\Memberships\Service\Exceptions\MemberNotFoundException;
use Siren\Memberships\Service\Services\MembershipService;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\Users\Core\Interfaces\SessionAuthMiddleware;
use Siren\Memberships\Core\Interfaces\AdminAuthMiddleware;
use Siren\Users\Service\Providers\AuthServiceConfigurationProvider;

/**
 * Removes a member from the admin's current organization.
 *
 * Endpoint: DELETE /auth/members/{userId}
 *
 * The org is the admin's own, from the session. Removing the last admin is
 * refused so an org can never lock itself out. Requires an admin session
 * ({@see AdminAuthMiddleware}).
 *
 * @see \Siren\Memberships\Service\Services\MembershipService::removeMember
 */
class RemoveMember implements Controller, HasInterceptors, HasMiddleware
{
    use WithEndpointBase;

    protected Response $response;
    protected MembershipService $memberships;
    protected CurrentUserResolverStrategy $userResolver;
    protected TenantContextProvider $tenantContext;
    protected LoggerStrategy $logger;
    protected SessionAuthMiddleware $jwtAuth;
    protected AdminAuthMiddleware $requiresAdmin;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;

    public function __construct(
        Response                         $response,
        AuthServiceConfigurationProvider $config,
        MembershipService                $memberships,
        CurrentUserResolverStrategy      $userResolver,
        TenantContextProvider            $tenantContext,
        LoggerStrategy                   $logger,
        SessionAuthMiddleware                $jwtAuth,
        AdminAuthMiddleware          $requiresAdmin,
        ResponseNormalizerInterceptor    $responseNormalizerInterceptor
    ) {
        $this->endpointBaseConfigProvider = $config;
        $this->response = $response;
        $this->memberships = $memberships;
        $this->userResolver = $userResolver;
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
        $user = $this->userResolver->getCurrentUser();

        if ($user === null) {
            $this->response->setError('Not authenticated.', 401);
            return $this->response;
        }

        $userId = (int) $request->getParam('userId');

        if ($userId <= 0) {
            $this->response->setError('A member id is required.', 400);
            return $this->response;
        }

        try {
            $this->memberships->removeMember($this->tenantContext->getOrgId(), $userId);
            $this->response->setStatus(204);
        } catch (MemberNotFoundException $e) {
            $this->response->setError($e->getMessage(), 404);
        } catch (LastAdminException $e) {
            $this->response->setError($e->getMessage(), 409);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong.', 500);
        }

        return $this->response;
    }

    public function getMethod(): string
    {
        return Method::Delete;
    }

    protected function getEndpointTail(): string
    {
        return '/members/{userId}';
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor];
    }
}
