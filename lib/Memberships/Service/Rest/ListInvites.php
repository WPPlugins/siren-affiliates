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
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\Users\Core\Interfaces\SessionAuthMiddleware;
use Siren\Users\Service\Providers\AuthServiceConfigurationProvider;

/**
 * Lists the invitations to the admin's current organization that nobody has
 * accepted yet.
 *
 * Endpoint: GET /auth/invites
 *
 * Adding an email with no Siren account sends an invitation and creates no
 * member, so the members list alone cannot show that an invite is outstanding.
 * The org is the admin's own, from the session. Requires an admin session
 * ({@see AdminAuthMiddleware}).
 *
 * Response: { "invites": [{ "id", "email", "role", "invitedAt", "expiresAt", "expired" }] }
 *
 * @see \Siren\Memberships\Core\Services\OrgInviteService::listPending
 */
class ListInvites implements Controller, HasInterceptors, HasMiddleware
{
    use WithEndpointBase;
    use PresentsInvites;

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

        try {
            $invites = $this->invites->listPending($this->tenantContext->getOrgId());
            $this->response->setJson(['invites' => array_map([$this, 'presentInvite'], $invites)])->setStatus(200);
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
        return '/invites';
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor];
    }
}
