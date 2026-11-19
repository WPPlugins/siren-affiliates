<?php

namespace Siren\Memberships\Service\Rest;

use Siren\Validations\Core\IsText;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\TermsAcceptances\Core\Enums\AcceptanceContext;
use Siren\TermsAcceptances\Core\Services\TermsAcceptanceService;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Memberships\Core\Models\OrgInvite;
use Siren\Memberships\Core\Services\OrgInviteService;
use Siren\Memberships\Service\Services\MembershipService;
use Siren\Memberships\Service\Exceptions\InvalidInviteException;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\Users\Core\Interfaces\AuthRateLimiterFactory;
use Siren\Users\Core\Services\PasswordPolicy;
use Siren\Users\Service\Exceptions\ExpiredExternalSignInException;
use Siren\Users\Service\Exceptions\ExternalIdentityMismatchException;
use Siren\Users\Service\Exceptions\InvalidCredentialsException;
use Siren\Users\Service\Exceptions\PasswordRejectedException;
use Siren\Users\Service\Providers\AuthServiceConfigurationProvider;
use Siren\Users\Service\Services\AuthService;
use Siren\Users\Service\Services\ExternalSignInService;

/**
 * Public endpoint that redeems an invitation: the invited person sets a
 * password and, in one step, gets an account and a membership in the org that
 * invited them, with the role the inviter chose.
 *
 * It is the invite mirror of {@see \Siren\Users\Service\Rest\RegisterOrg}: same
 * `AuthService::register()` provisions identity and creates the user, but the
 * org and role come from the token, not the request — the caller can't pick
 * their own org or elevate their own role. The token is single-use and burned
 * on success.
 *
 * `register()` writes the membership row itself and announces nothing, because
 * it also serves org signup and collaborator registration. An invite adds a
 * person to an existing org's roster, so this endpoint announces the new seat
 * through {@see MembershipService::announceMemberAdded()}, the same seam
 * adding an existing account uses. Listeners use that fact to attach the member
 * to the org's plan, and without it the member's next sign-in finds no
 * subscription.
 *
 * Instead of a password, the invitee can send the `identityToken` they got by
 * signing in with Google, GitHub or Microsoft
 * ({@see \Siren\Users\Service\Rest\CompleteExternalSignIn}). That works only
 * when the account they signed in with has the invited email address.
 *
 * The invite screen tells the invitee that accepting means agreeing to the
 * Terms of Service and Privacy Policy, so an accepted invite records that
 * agreement for the org ({@see TermsAcceptanceService}).
 */
class AcceptInvite implements Controller, HasMiddleware, HasValidations
{
    use WithEndpointBase;

    public function __construct(
        AuthServiceConfigurationProvider  $config,
        protected Response                $response,
        protected AuthService             $authService,
        protected OrgInviteService        $invites,
        protected TenantContextProvider   $tenantContext,
        protected LoggerStrategy          $logger,
        protected AuthRateLimiterFactory  $rateLimitFactory,
        protected MembershipService       $members,
        protected PasswordPolicy          $passwordPolicy,
        protected ExternalSignInService   $externalSignIn,
        protected TermsAcceptanceService  $termsAcceptances,
    ) {
        $this->endpointBaseConfigProvider = $config;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            // A redemption endpoint is a token-guessing surface: bound it.
            // Five tries per fifteen minutes for one token from one address,
            // thirty from one address across all tokens.
            $this->rateLimitFactory->forAccountEndpoint('accept-invite', 'token', 5, 30, 900),
            new ValidationMiddleware($this),
        ];
    }

    public function getResponse(Request $request): Response
    {
        $token = trim((string) $request->getParam('token'));
        $password = (string) $request->getParam('password');
        $identityToken = trim((string) $request->getParam('identityToken'));

        if ($token === '' || ($password === '' && $identityToken === '')) {
            $this->response->setError('Token and password are required.', 400);
            return $this->response;
        }

        // Length and common-password rules need nothing but the password, so
        // they run before the token is looked up.
        $weakness = $identityToken === '' ? $this->passwordPolicy->check($password) : null;
        if ($weakness !== null) {
            $this->response->setError($weakness, 400);
            return $this->response;
        }

        try {
            $invite = $this->invites->resolvePending($token);

            // Checked again once the invite names the address, so the
            // address itself can be refused as a password.
            $weakness = $identityToken === '' ? $this->passwordPolicy->check($password, [$invite->getEmail()]) : null;
            if ($weakness !== null) {
                $this->response->setError($weakness, 400);
                return $this->response;
            }

            // Membership creation is tenant-scoped, so point the context at the
            // invited org before registering the new account into it.
            $this->tenantContext->setOrgId($invite->getOrgId());

            $result = $identityToken !== ''
                ? $this->externalSignIn->register(
                    $identityToken,
                    $invite->getEmail(),
                    $invite->getOrgId(),
                    $invite->getRole()
                )
                : $this->authService->register(
                    $invite->getEmail(),
                    $password,
                    $invite->getOrgId(),
                    $invite->getRole(),
                    // The token only ever went to the invited address, so
                    // holding it proves the person reads mail there.
                    true
                );

            // The invitee now holds a seat. Announced before the token is
            // burned, so a failure there cannot leave a member who exists and
            // was never announced.
            $this->announceMember($invite, $result);

            // Accepting the invite is accepting the Terms of Service and
            // Privacy Policy the screen named. Never fails the acceptance.
            $this->recordAcceptance($invite, $result);

            // Burn the token only after the account is really provisioned, so a
            // provisioning failure leaves the invite redeemable on retry.
            $this->invites->markUsed($invite);

            // The session is issued again last, so it carries the plan the
            // announcement just attached the member to.
            $result = $this->reissueSession($result);

            $this->response->setJson(array_merge($result, [
                'org' => ['orgId' => $invite->getOrgId(), 'role' => $invite->getRole()],
            ]))->setStatus(201);
        } catch (InvalidInviteException $e) {
            $this->response->setError($e->getMessage(), 410);
        } catch (ExternalIdentityMismatchException $e) {
            // Signed in as someone other than the invited address. The
            // invite stays redeemable with the right account or a password.
            $this->response->setError($e->getMessage(), 403);
        } catch (ExpiredExternalSignInException $e) {
            $this->response->setError($e->getMessage(), 401);
        } catch (DuplicateEntryException | InvalidCredentialsException $e) {
            // The email already has an account: a duplicate on create, or —
            // the realistic case, since the invitee is setting a fresh password
            // — a credential mismatch when register() verifies the existing
            // identity. Both collapse to the same "sign in instead" so we never
            // signal whether the password was right (mirrors RegisterOrg).
            $this->response->setError('An account already exists for this email. Please sign in instead.', 409);
        } catch (PasswordRejectedException $e) {
            // The identity authority has its own password rules. Its reason
            // is written for the invitee, and the invite stays redeemable.
            $this->response->setError($e->getMessage(), 400);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong.', 500);
        } catch (\Throwable $e) {
            // Provisioning outage and the like — the invite is still redeemable.
            $this->logger->error('Invite acceptance failed: ' . $e->getMessage());
            $this->response->setError('Could not complete signup. Please try again.', 502);
        }

        return $this->response;
    }

    /**
     * Tells the rest of the system that the invitee is now on the org's roster.
     *
     * The account exists by now and cannot be registered a second time, so a
     * listener that fails must not turn the acceptance into an error the
     * invitee cannot retry. The failure is logged and the acceptance stands.
     *
     * @param array<string, mixed> $result What register() returned.
     */
    protected function announceMember(OrgInvite $invite, array $result): void
    {
        $user = $result['user'] ?? null;
        $userId = is_array($user) ? ($user['id'] ?? null) : null;

        if (!is_int($userId)) {
            $this->logger->error('Invite accepted without a user id, so the new member was not announced.');
            return;
        }

        try {
            $this->members->announceMemberAdded(
                $invite->getOrgId(),
                $userId,
                $invite->getEmail(),
                $invite->getRole(),
                true
            );
        } catch (\Throwable $e) {
            $this->logger->error('Announcing the invited member failed: ' . $e->getMessage());
        }
    }

    /**
     * Records the invitee's acceptance of the Terms of Service and Privacy
     * Policy for the org that invited them. A failure is logged and the
     * acceptance of the invite stands.
     *
     * @param array<string, mixed> $result What register() returned.
     */
    protected function recordAcceptance(OrgInvite $invite, array $result): void
    {
        $user = $result['user'] ?? null;
        $userId = is_array($user) && is_numeric($user['id'] ?? null) ? (int) $user['id'] : null;

        if ($userId === null) {
            $this->logger->error('Invite accepted without a user id, so the terms acceptance was not recorded.');
            return;
        }

        $this->termsAcceptances->recordQuietly($userId, $invite->getOrgId(), AcceptanceContext::TeamInvite);
    }

    /**
     * Issues the session again now that the member is attached to the org.
     *
     * register() reads the member's plan before the announcement above, so the
     * tokens it returns carry no plan. A refresh reads the plan again. When
     * that fails, because the entitlement service is down or the org has no
     * plan, the tokens from register() still work and the acceptance stands.
     *
     * @param array<string, mixed> $result What register() returned.
     * @return array<string, mixed>
     */
    protected function reissueSession(array $result): array
    {
        $refreshToken = $result['refreshToken'] ?? null;

        if (!is_string($refreshToken) || $refreshToken === '') {
            return $result;
        }

        try {
            return array_merge($result, $this->authService->refreshToken($refreshToken));
        } catch (\Throwable $e) {
            return $result;
        }
    }

    public function getMethod(): string
    {
        return Method::Post;
    }

    protected function getEndpointTail(): string
    {
        return '/accept-invite';
    }

    /**
     * @inheritDoc
     */
    public function getValidations(): array
    {
        return [
            'token' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsText(512, 1)),
            // The upper bound keeps a very long string from reaching the password
            // hash. The lower bound and the other rules belong to the password
            // policy, which answers with its own message.
            // Required unless an identity token stands in for it, which
            // getResponse() checks.
            'password' => (new ValidationSet())
                ->addValidation(fn() => (new IsText(1024))->nullable()),
            'identityToken' => (new ValidationSet())
                ->addValidation(fn() => (new IsText(4096))->nullable()),
        ];
    }
}
