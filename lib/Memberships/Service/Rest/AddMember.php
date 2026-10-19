<?php

namespace Siren\Memberships\Service\Rest;

use Siren\Validations\Core\IsEmailAddress;
use Siren\Validations\Core\IsText;
use Siren\Memberships\Service\Datastores\Membership\MembershipsTable;
use Siren\Memberships\Service\Datastores\OrgInvite\OrgInvitesTable;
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
use Siren\Memberships\Service\Exceptions\MemberAlreadyExistsException;
use Siren\Memberships\Service\Exceptions\MemberNotFoundException;
use Siren\Memberships\Core\Services\OrgInviteService;
use Siren\Memberships\Service\Services\MembershipService;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\Users\Core\Interfaces\SessionAuthMiddleware;
use Siren\Memberships\Core\Interfaces\AdminAuthMiddleware;
use Siren\Users\Service\Providers\AuthServiceConfigurationProvider;

/**
 * Adds an existing user (by email) to the admin's current organization.
 *
 * Endpoint: POST /auth/members  { email, role }
 *
 * The target org is the admin's own, taken from the session. An existing
 * account is added immediately (201); an email with no account yet is invited
 * (202) — an {@see OrgInviteService} token is issued and emailed, and they join
 * on accepting. Requires an admin session ({@see AdminAuthMiddleware}).
 *
 * @see \Siren\Memberships\Service\Services\MembershipService::addMember
 * @see \Siren\Memberships\Core\Services\OrgInviteService
 */
class AddMember implements Controller, HasInterceptors, HasMiddleware, HasValidations
{
    use WithEndpointBase;

    protected Response $response;
    protected MembershipService $memberships;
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
        MembershipService                $memberships,
        OrgInviteService                 $invites,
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
        $this->invites = $invites;
        $this->userResolver = $userResolver;
        $this->tenantContext = $tenantContext;
        $this->logger = $logger;
        $this->jwtAuth = $jwtAuth;
        $this->requiresAdmin = $requiresAdmin;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
    }

    /** Shown to the admin when the invite was saved and its email did not go out. */
    public const EMAIL_NOT_SENT = 'The invitation was created, but the email could not be sent. '
        . 'It is listed under pending invitations, where you can send it again.';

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

        $email = trim((string) $request->getParam('email'));
        // Accepts the platform manager role's old name from clients loaded
        // before the rename.
        $role = Roles::normalize((string) $request->getParam('role'));

        if ($email === '' || $role === '') {
            $this->response->setError('Email and role are required.', 400);
            return $this->response;
        }

        try {
            $membership = $this->memberships->addMember($this->tenantContext->getOrgId(), $email, $role);
            $this->response->setJson(['member' => [
                'userId' => $membership->getUserId(),
                'email' => $email,
                'role' => $membership->getRole(),
                'status' => $membership->getStatus(),
            ]])->setStatus(201);
        } catch (InvalidRoleException $e) {
            $this->response->setError($e->getMessage(), 422);
        } catch (MemberNotFoundException $e) {
            // No account for that email yet — invite them instead of failing.
            // The role was already validated by addMember() above, so only a
            // datastore fault can go wrong here.
            try {
                $issued = $this->invites->invite($this->tenantContext->getOrgId(), $email, $role);
                $body = ['invited' => ['email' => $email, 'role' => $role], 'emailSent' => $issued->emailWasSent()];

                if (!$issued->emailWasSent()) {
                    // The invite is saved and listed as pending, so the admin
                    // has a way forward. They must not wait on an email that
                    // was never sent. The cause is in the log, not here.
                    $body['warning'] = self::EMAIL_NOT_SENT;
                }

                $this->response->setJson($body)->setStatus(202);
            } catch (DatastoreErrorException $inner) {
                $this->logger->logException($inner);
                $this->response->setError('Something went wrong.', 500);
            }
        } catch (MemberAlreadyExistsException $e) {
            $this->response->setError($e->getMessage(), 409);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong.', 500);
        }

        return $this->response;
    }

    public function getMethod(): string
    {
        return Method::Post;
    }

    protected function getEndpointTail(): string
    {
        return '/members';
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
            // The address is stored on the invite and an email is sent to it.
            // "nope" used to be accepted, stored and mailed.
            'email' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsEmailAddress(OrgInvitesTable::EMAIL_LENGTH)),
            // The role itself is checked against the assignable roles in getResponse().
            'role' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsText(MembershipsTable::ROLE_LENGTH, 1)),
        ];
    }
}
