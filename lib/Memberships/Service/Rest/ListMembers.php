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
use Siren\Core\Service\Middlewares\PageSizeMiddleware;
use Siren\Core\Service\Services\ListTotal;
use Siren\Memberships\Service\Services\MembershipService;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\Users\Core\Interfaces\SessionAuthMiddleware;
use Siren\Memberships\Core\Interfaces\AdminAuthMiddleware;
use Siren\Users\Service\Providers\AuthServiceConfigurationProvider;

/**
 * Lists the members of the authenticated admin's current organization.
 *
 * Endpoint: GET /auth/members
 *
 * The org is taken from the access token (via the resolved session), never from
 * the request, so an admin can only ever list their own org's members. Requires
 * an admin session ({@see AdminAuthMiddleware}).
 *
 * @see \Siren\Memberships\Service\Services\MembershipService::listMembers
 */
class ListMembers implements Controller, HasInterceptors, HasMiddleware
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
        return [$this->jwtAuth, $this->requiresAdmin, new PageSizeMiddleware(PageSizeMiddleware::MAX_PAGE_SIZE)];
    }

    public function getResponse(Request $request): Response
    {
        $user = $this->userResolver->getCurrentUser();

        if ($user === null) {
            $this->response->setError('Not authenticated.', 401);
            return $this->response;
        }

        try {
            $page = $this->memberships->listMembersPage(
                $this->tenantContext->getOrgId(),
                ListTotal::pageSize($request),
                ListTotal::offset($request)
            );

            // `number` (1 to 200, default 200) and `offset` page the list.
            // The total is in the body and in the header the other lists set.
            ListTotal::report($this->response, $page['total']);
            $this->response->setJson(['members' => $page['members'], 'total' => $page['total']])->setStatus(200);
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
        return '/members';
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor];
    }
}
