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
use Siren\Memberships\Core\Interfaces\AdminAuthMiddleware;
use Siren\Memberships\Core\Services\OrgInviteService;
use Siren\Memberships\Core\Exceptions\InviteNotFoundException;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\Users\Core\Interfaces\SessionAuthMiddleware;
use Siren\Users\Service\Providers\AuthServiceConfigurationProvider;

/**
 * Cancels a pending invitation.
 *
 * Endpoint: DELETE /auth/invites/{inviteId}
 *
 * Every unaccepted invite the org sent to the same address goes with it, so no
 * earlier email keeps a working link. The org is the admin's own, from the
 * session, so an invite from another organization answers 404. Requires an
 * admin session ({@see AdminAuthMiddleware}).
 *
 * @see \Siren\Memberships\Core\Services\OrgInviteService::revoke
 */
class RevokeInvite implements Controller, HasInterceptors, HasMiddleware
{
    use WithEndpointBase;

    protected Response $response;
    protected OrgInviteService $invites;
    protected CurrentUserResolverStrategy $userResolver;
    protected TenantContextProvider $tenantContext;
    protected LoggerStrategy $logger;
    protected SessionAuthMiddleware $jwtAuth;
    protected AdminAuthMiddleware $requiresAdmin;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;

    public function __construct(
        Response                         $response,
        AuthServiceConfigurationProvider $config,
        OrgInviteService                 $invites,
        CurrentUserResolverStrategy      $userResolver,
        TenantContextProvider            $tenantContext,
        LoggerStrategy                   $logger,
        SessionAuthMiddleware            $jwtAuth,
        AdminAuthMiddleware              $requiresAdmin,
        ResponseNormalizerInterceptor    $responseNormalizerInterceptor
    ) {
        $this->endpointBaseConfigProvider = $config;
        $this->response = $response;
        $this->invites = $invites;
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
        if ($this->userResolver->getCurrentUser() === null) {
            $this->response->setError('Not authenticated.', 401);
            return $this->response;
        }

        $inviteId = (int) $request->getParam('inviteId');

        if ($inviteId <= 0) {
            $this->response->setError('An invitation id is required.', 400);
            return $this->response;
        }

        try {
            $this->invites->revoke($this->tenantContext->getOrgId(), $inviteId);
            $this->response->setStatus(204);
        } catch (InviteNotFoundException $e) {
            $this->response->setError($e->getMessage(), 404);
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
        return '/invites/{inviteId}';
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor];
    }
}
