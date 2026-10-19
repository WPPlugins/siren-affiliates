<?php

namespace Siren\Memberships\Service\Rest;

use Siren\Validations\Core\IsText;
use Siren\Validations\Core\IsWholeNumber;
use Siren\Validations\Core\Limits;
use Siren\Memberships\Service\Datastores\Membership\MembershipsTable;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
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
use Siren\Memberships\Core\Enums\Roles;
use Siren\Memberships\Service\Exceptions\InvalidRoleException;
use Siren\Memberships\Service\Exceptions\LastAdminException;
use Siren\Memberships\Service\Exceptions\MemberNotFoundException;
use Siren\Memberships\Service\Services\MembershipService;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\Users\Core\Interfaces\SessionAuthMiddleware;
use Siren\Memberships\Core\Interfaces\AdminAuthMiddleware;
use Siren\Users\Service\Providers\AuthServiceConfigurationProvider;

/**
 * Changes a member's role within the admin's current organization.
 *
 * Endpoint: PATCH /auth/members/{userId}  { role }
 *
 * The org is the admin's own, from the session. Demoting the last admin is
 * refused so an org can never lose its ability to manage itself. Requires an
 * admin session ({@see AdminAuthMiddleware}).
 *
 * @see \Siren\Memberships\Service\Services\MembershipService::changeRole
 */
class UpdateMemberRole implements Controller, HasInterceptors, HasMiddleware, HasValidations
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
        return [$this->jwtAuth, $this->requiresAdmin, new ValidationMiddleware($this)];
    }

    public function getResponse(Request $request): Response
    {
        $user = $this->userResolver->getCurrentUser();

        if ($user === null) {
            $this->response->setError('Not authenticated.', 401);
            return $this->response;
        }

        $userId = (int) $request->getParam('userId');
        // Accepts the platform manager role's old name from clients loaded
        // before the rename.
        $role = Roles::normalize((string) $request->getParam('role'));

        if ($userId <= 0 || $role === '') {
            $this->response->setError('A member id and role are required.', 400);
            return $this->response;
        }

        try {
            $membership = $this->memberships->changeRole($this->tenantContext->getOrgId(), $userId, $role);
            $this->response->setJson(['member' => [
                'userId' => $membership->getUserId(),
                'role' => $membership->getRole(),
                'status' => $membership->getStatus(),
            ]])->setStatus(200);
        } catch (InvalidRoleException $e) {
            $this->response->setError($e->getMessage(), 422);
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
        return Method::Patch;
    }

    protected function getEndpointTail(): string
    {
        return '/members/{userId}';
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor];
    }

    /**
     * @inheritDoc
     */
    public function getValidations(): array
    {
        return [
            'userId' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsWholeNumber(1, Limits::MAX_SAFE_INTEGER)),
            // The role itself is checked against the assignable roles in getResponse().
            'role' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsText(MembershipsTable::ROLE_LENGTH, 1)),
        ];
    }
}
