<?php

namespace Siren\Users\Service\Services;

use Siren\Vendor\PHPNomad\Auth\Exceptions\JwtException;
use Siren\Vendor\PHPNomad\Auth\Interfaces\JwtStrategy;
use Siren\Vendor\PHPNomad\Auth\Interfaces\SecretProvider;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Memberships\Core\Datastores\Membership\Interfaces\MembershipDatastore;
use Siren\Memberships\Core\Enums\Roles;
use Siren\Memberships\Core\Models\Membership;
use Siren\Organizations\Core\Datastores\Org\Interfaces\OrgDatastore;
use Siren\Users\Core\Datastores\User\Interfaces\UserDatastore;
use Siren\Users\Core\Enums\EmailConfirmationOutcome;
use Siren\Users\Core\Enums\EntitlementStatus;
use Siren\Users\Core\Enums\IdentityOutcome;
use Siren\Users\Core\Enums\ProvisionOutcome;
use Siren\Users\Core\Interfaces\EntitlementProvider;
use Siren\Users\Core\Interfaces\IdentityProvider;
use Siren\Users\Core\Interfaces\IdentityProvisioner;
use Siren\Users\Core\Interfaces\PasswordHasher;
use Siren\Users\Core\Events\UserAuthenticated;
use Siren\Users\Core\Models\User;
use Siren\Users\Service\Exceptions\EmailConfirmationRequiredException;
use Siren\Users\Service\Exceptions\EntitlementException;
use Siren\Users\Service\Exceptions\InvalidConfirmationCodeException;
use Siren\Users\Service\Exceptions\InvalidCredentialsException;
use Siren\Users\Service\Exceptions\SignInRefusedException;
use Siren\Users\Service\Exceptions\PasswordRejectedException;
use Siren\Users\Service\Exceptions\ProvisioningException;

class AuthService
{
    protected UserDatastore $userDatastore;
    protected MembershipDatastore $membershipDatastore;
    protected OrgDatastore $orgDatastore;
    protected PasswordHasher $passwordHasher;
    protected JwtStrategy $jwtStrategy;
    protected SecretProvider $secretProvider;
    protected IdentityProvider $identityProvider;
    protected IdentityProvisioner $identityProvisioner;
    protected EntitlementProvider $entitlementProvider;
    protected EventStrategy $events;

    /**
     * Token TTL in seconds (1 hour).
     */
    protected const TOKEN_TTL = 3600;

    /**
     * Refresh token TTL in seconds (30 days).
     */
    protected const REFRESH_TOKEN_TTL = 2592000;

    /**
     * Refuses tokens issued before an account left an org, such as by
     * unlinking its collaborator there. Null where nothing raises floors.
     */
    protected ?OrgSessionFloors $sessionFloors = null;

    /**
     * Verification token TTL in seconds (5 minutes).
     */
    protected const VERIFICATION_TOKEN_TTL = 300;

    /**
     * Email confirmation token TTL in seconds (1 hour), as long as the code
     * the identity authority emails stays good.
     */
    protected const CONFIRMATION_TOKEN_TTL = 3600;

    public function __construct(
        UserDatastore       $userDatastore,
        MembershipDatastore $membershipDatastore,
        OrgDatastore        $orgDatastore,
        PasswordHasher      $passwordHasher,
        JwtStrategy         $jwtStrategy,
        SecretProvider      $secretProvider,
        IdentityProvider    $identityProvider,
        IdentityProvisioner $identityProvisioner,
        EntitlementProvider $entitlementProvider,
        EventStrategy       $events,
        ?OrgSessionFloors   $sessionFloors = null
    ) {
        $this->sessionFloors = $sessionFloors;
        $this->userDatastore = $userDatastore;
        $this->membershipDatastore = $membershipDatastore;
        $this->orgDatastore = $orgDatastore;
        $this->passwordHasher = $passwordHasher;
        $this->jwtStrategy = $jwtStrategy;
        $this->secretProvider = $secretProvider;
        $this->identityProvider = $identityProvider;
        $this->identityProvisioner = $identityProvisioner;
        $this->entitlementProvider = $entitlementProvider;
        $this->events = $events;
    }

    /**
     * Verifies a user's credentials against the identity authority.
     *
     * When an authoritative identity provider is configured (Zitadel on the
     * SaaS), it is the SOLE source of truth: a Verified outcome authenticates,
     * anything else rejects — local password hashes are never consulted, and
     * an authority outage means logins are unavailable rather than silently
     * downgraded to local verification.
     *
     * Only when no identity authority is configured (NullIdentityProvider —
     * dev, tests, platforms without Zitadel) does the local password hash
     * decide.
     *
     * The authority checks the account's own address, not the one typed,
     * so the two can differ only in the letter case of A to Z.
     *
     * @param User $user The local user record.
     * @param string $password The password to verify.
     * @return void
     * @throws InvalidCredentialsException When the credentials are invalid or
     *                                     the identity authority is unreachable.
     *
     * @see \Siren\Users\Core\Interfaces\IdentityProvider
     */
    protected function verifyIdentity(User $user, string $password): void
    {
        $verification = $this->identityProvider->verifyCredentials($user->getEmail(), $password);

        if ($verification->isVerified()) {
            return;
        }

        if ($this->identityProvider->isAuthoritative()) {
            if ($verification->getOutcome() === IdentityOutcome::Unavailable) {
                // Nothing was checked, so nothing was guessed.
                throw new SignInRefusedException('Authentication service is unavailable. Please try again shortly.', SignInRefusedException::REASON_PROVIDER_UNAVAILABLE);
            }

            throw new InvalidCredentialsException();
        }

        if (!$this->passwordHasher->verify($password, $user->getPasswordHash())) {
            throw new InvalidCredentialsException();
        }
    }

    /**
     * Checks the password against an identity-authority account that existed
     * before this registration, the way {@see verifyIdentity()} checks one
     * for a local user.
     *
     * @throws InvalidCredentialsException When the password is not that account's.
     * @throws ProvisioningException When the identity authority could not be asked.
     */
    protected function confirmExistingIdentity(string $email, string $password): void
    {
        $verification = $this->identityProvider->verifyCredentials($email, $password);

        if ($verification->isVerified()) {
            return;
        }

        if ($verification->getOutcome() === IdentityOutcome::Unavailable) {
            throw new ProvisioningException();
        }

        throw new InvalidCredentialsException();
    }

    /**
     * Refuses a session to an account whose email address nobody has confirmed.
     *
     * Runs after the password check, so only someone who knew the password
     * learns that the address is unconfirmed. They get a confirmation token
     * to send a new code and to confirm one, and the sign-in finishes then.
     *
     * Applies to addresses someone typed in: self-serve signup, a purchase,
     * and accounts made before confirmation was required. An invitation or a
     * collaborator invite confirms the address when the account is made, and
     * a sign-in through Google or GitHub never comes here.
     *
     * With no identity authority (dev, tests, WordPress) there is nothing to
     * confirm. An authority that cannot be asked refuses the sign-in, as a
     * password check it cannot answer does.
     *
     * @param User $user The account whose password was just verified.
     * @param int|null $orgId The org the sign-in asked for, if any. The token carries it.
     * @throws EmailConfirmationRequiredException When the address is not confirmed.
     * @throws SignInRefusedException When the identity authority could not be asked.
     */
    protected function requireConfirmedEmail(User $user, ?int $orgId): void
    {
        if (!$this->identityProvisioner->isAuthoritative()) {
            return;
        }

        $confirmation = $this->identityProvisioner->emailConfirmation($user->getEmail());

        if ($confirmation->isConfirmed()) {
            return;
        }

        if ($confirmation->getOutcome() === EmailConfirmationOutcome::Unavailable) {
            throw new SignInRefusedException('Authentication service is unavailable. Please try again shortly.', SignInRefusedException::REASON_PROVIDER_UNAVAILABLE);
        }

        // Unconfirmed, or the authority holds no account with exactly this
        // address, so nothing proves the person reads mail there.
        throw new EmailConfirmationRequiredException(\esc_html($this->buildConfirmationToken($user, $orgId)), $user->getEmail());
    }

    /**
     * Whether a session may be issued to this account without asking the
     * person to confirm the address first.
     *
     * @param User $user
     * @param string|null $provisionOutcome What creating the identity-authority
     *        account reported, when this call created or found it.
     */
    protected function addressIsConfirmed(User $user, ?string $provisionOutcome): bool
    {
        if (!$this->identityProvisioner->isAuthoritative()) {
            return true;
        }

        // Just created with an unconfirmed address. Asking again could miss
        // an account the authority's search has not indexed yet.
        if ($provisionOutcome === ProvisionOutcome::Created) {
            return false;
        }

        return $this->identityProvisioner->emailConfirmation($user->getEmail())->isConfirmed();
    }

    /**
     * What an account creation returns in place of a session while the
     * address waits to be confirmed.
     *
     * @return array{user: array<string, mixed>, emailConfirmationRequired: true, confirmationToken: string}
     */
    protected function pendingConfirmation(User $user, int $orgId, string $role): array
    {
        return [
            'user' => $this->userPayload($user, $role),
            'emailConfirmationRequired' => true,
            'confirmationToken' => $this->buildConfirmationToken($user, $orgId),
        ];
    }

    /**
     * The hash to store for a local user row.
     *
     * Only platforms WITHOUT an authoritative identity provider (local dev,
     * tests) authenticate against the local hash, so only they store one.
     * Under an authoritative provider (Zitadel on SaaS) the credential lives
     * exclusively in the identity authority: storing a parallel hash here
     * would be dead weight at best and a leaked-backup credential at worst.
     *
     * @param string $password
     * @return string The hash, or '' when the identity authority owns credentials.
     */
    protected function localPasswordHash(string $password): string
    {
        return $this->identityProvider->isAuthoritative() ? '' : $this->passwordHasher->hash($password);
    }

    /**
     * Resolves the entitlements an account's session carries.
     *
     * Runs AFTER identity is verified, so a caller with wrong credentials
     * never learns anything about an account's subscription state. Having an
     * account is enough to sign in. An account with no plan, a lapsed plan or
     * an ended trial gets a session with no capabilities (an empty list), and
     * the paid screens decline on their own. Unavailable still fails CLOSED:
     * an entitlement-authority outage must not hand out a session whose
     * capabilities nobody could check.
     *
     * With no entitlement authority configured (NullEntitlementProvider:
     * dev, tests, WordPress builds), the check always reports Active and
     * the session stays unrestricted, so those environments don't change.
     *
     * On an Active check, returns the capability tokens the account holds
     * when the authority is authoritative, or null when it is not.
     *
     * @param string $email The verified account email.
     * @return string[]|null Capability tokens, [] for a session with none, or null for an unrestricted session.
     * @throws EntitlementException When the entitlement authority is unreachable.
     *
     * @see \Siren\Users\Core\Interfaces\EntitlementProvider
     */
    protected function enforceEntitlement(string $email): ?array
    {
        $check = $this->entitlementProvider->check($email);

        if ($check->isActive()) {
            return $this->entitlementProvider->isAuthoritative() ? $check->getEntitlements() : null;
        }

        $status = $check->getStatus();

        // No plan, a lapsed plan and an ended trial all sign in with no
        // capabilities. The account upgrades when the store moves to Cloud.
        if ($status === EntitlementStatus::None || $status === EntitlementStatus::Lapsed) {
            return [];
        }

        // Unavailable (or anything unexpected) — FAIL CLOSED.
        throw new EntitlementException(
            'Account service is unavailable. Please try again shortly.',
            EntitlementException::CODE_ENTITLEMENTS_UNAVAILABLE
        );
    }

    /**
     * The entitlements for a token being issued against one membership.
     *
     * Collaborator-role memberships are not billable seats, so the
     * subscription gate never runs for them — but their sessions are
     * ALWAYS restricted (an explicit empty claim, even on platforms with
     * no entitlement authority): the role itself is the restriction, and
     * a collaborator token must never unlock the org's admin features.
     *
     * Every other role goes through {@see enforceEntitlement()} unchanged.
     *
     * @param string $email The verified account email.
     * @param string $role The membership role the token is scoped to.
     * @return string[]|null Capability tokens, [] for a restricted
     *                       collaborator session, or null for unrestricted.
     * @throws EntitlementException
     */
    protected function entitlementsForRole(string $email, string $role): ?array
    {
        if ($role === Roles::Collaborator) {
            return [];
        }

        return $this->enforceEntitlement($email);
    }

    /**
     * Authenticates a user by email and password, returning JWT tokens.
     *
     * Looks up the global user by email, verifies password, then looks up
     * the membership for the specified site to get the user's role.
     *
     * @param string $email
     * @param string $password
     * @param int $orgId
     * @return array{accessToken: string, refreshToken: string, user: array}
     * @throws InvalidCredentialsException
     * @throws DatastoreErrorException
     */
    public function login(string $email, string $password, int $orgId): array
    {
        try {
            $user = $this->userDatastore->getByEmail($email);
        } catch (RecordNotFoundException $e) {
            throw new InvalidCredentialsException();
        }

        $this->verifyIdentity($user, $password);
        $this->requireConfirmedEmail($user, $orgId);

        return $this->completeLogin($user, $orgId);
    }

    /**
     * Signs in a person whose identity the identity authority has already
     * confirmed, such as through Google, scoped to one org. Same result and
     * refusals as {@see login()} after its credential check.
     *
     * The caller must have proved who the person is. This method does not.
     *
     * @param string $email The address the identity authority confirmed.
     * @param int $orgId
     * @return array{accessToken: string, refreshToken: string, user: array<string, mixed>}
     * @throws InvalidCredentialsException When there is no account for the address.
     * @throws DatastoreErrorException
     *
     * @see \Siren\Users\Service\Services\ExternalSignInService
     */
    public function loginVerifiedIdentity(string $email, int $orgId): array
    {
        try {
            $user = $this->userDatastore->getByEmail($email);
        } catch (RecordNotFoundException $e) {
            throw new InvalidCredentialsException();
        }

        return $this->completeLogin($user, $orgId);
    }

    /**
     * Everything {@see login()} does once the person's identity is confirmed.
     *
     * @return array{accessToken: string, refreshToken: string, user: array<string, mixed>}
     * @throws DatastoreErrorException
     */
    protected function completeLogin(User $user, int $orgId): array
    {
        if ($user->getStatus() !== 'active') {
            throw new SignInRefusedException('Account is not active.', SignInRefusedException::REASON_ACCOUNT_NOT_ACTIVE);
        }

        $this->events->broadcast(new UserAuthenticated($user->getId(), $user->getEmail()));

        try {
            $membership = $this->membershipDatastore->getByUserAndOrg($user->getId(), $orgId);
        } catch (RecordNotFoundException $e) {
            throw new SignInRefusedException('No membership for this site.', SignInRefusedException::REASON_NO_MEMBERSHIP);
        }

        if ($membership->getStatus() !== 'active') {
            throw new SignInRefusedException('Membership is not active.', SignInRefusedException::REASON_NO_MEMBERSHIP);
        }

        $entitlements = $this->entitlementsForRole($user->getEmail(), $membership->getRole());

        return $this->buildTokenResponse($user, $orgId, $membership->getRole(), $entitlements);
    }

    /**
     * Registers a user and creates a membership, returning JWT tokens.
     *
     * Uses a find-or-create pattern for the user: if a user with the given email
     * already exists (joining a second site), the password must match. A new
     * membership is always created for the site.
     *
     * The same holds when only the identity authority has an account for the
     * address, such as one a website purchase created. Its password must
     * match too, so typing someone else's address never attaches their
     * account here.
     *
     * A new identity-authority account records the address as unconfirmed
     * unless `$emailConfirmed` says the person already proved they own it.
     * Only pass true after the person used something sent to that address,
     * such as an invitation token.
     *
     * When the address is not confirmed, the account and membership are made
     * but no session is issued. The result then has no tokens. It says
     * `emailConfirmationRequired` and carries a `confirmationToken` for
     * {@see confirmEmail()}, which issues the session once the address is
     * confirmed.
     *
     * @param string $email
     * @param string $password
     * @param int $orgId
     * @param string $role
     * @param bool $emailConfirmed Whether the person proved they read mail at this address.
     * @return array{accessToken?: string, refreshToken?: string, user: array<string, mixed>, emailConfirmationRequired?: true, confirmationToken?: string}
     * @throws InvalidCredentialsException If existing user's password doesn't match.
     * @throws PasswordRejectedException If the identity authority refuses the password.
     * @throws ProvisioningException If the identity authority is unavailable.
     * @throws DuplicateEntryException If membership already exists for this user+site, or
     *                                   another account's address only looks like this one.
     * @throws DatastoreErrorException
     */
    public function register(string $email, string $password, int $orgId, string $role = 'admin', bool $emailConfirmed = false): array
    {
        $provisionOutcome = null;

        try {
            $user = $this->userDatastore->getByEmail($email);
            // User exists — verify credentials (they're joining a new site).
            // Identity-authority-first so a Zitadel-migrated user's current
            // password works even when the local hash is stale.
            $this->verifyIdentity($user, $password);
        } catch (RecordNotFoundException $e) {
            $this->refuseLookAlike($email);

            // New account: create it in the identity authority FIRST, so that
            // when an authoritative provider (Zitadel) owns login the account
            // can actually authenticate afterward. A provisioning outage must
            // not leave behind a local user that can never log in.
            $provision = $emailConfirmed
                ? $this->identityProvisioner->provisionUserWithConfirmedEmail($email, $password)
                : $this->identityProvisioner->provisionUser($email, $password);
            if ($provision->wasRejected()) {
                // The authority has its own password rules. Pass its reason
                // on so the person can choose a password it will take.
                throw new PasswordRejectedException(\esc_html((string) $provision->getReason()));
            }
            if (!$provision->canProceed()) {
                throw new ProvisioningException();
            }

            $provisionOutcome = $provision->getOutcome();

            // The authority already had an account for this address, made by
            // another flow, and left it unchanged. Only someone who can sign
            // in to that account may attach it to a Siren account.
            if ($provision->getOutcome() === ProvisionOutcome::AlreadyExists) {
                $this->confirmExistingIdentity($email, $password);
            }

            // New user — create the local record. The stored hash is only a
            // login factor when no authoritative identity provider is
            // configured (local dev, tests); under an authoritative provider
            // the local hash is never consulted, so no password material is
            // stored at all — a copied database must not leak a second,
            // shadow credential for every account.
            $created = $this->userDatastore->create([
                'email' => $email,
                'passwordHash' => $this->localPasswordHash($password),
                'status' => 'active',
            ]);

            if (!$created instanceof User) {
                throw new DatastoreErrorException('Failed to create the user account.');
            }

            $user = $created;
        }

        // Create membership (DuplicateEntryException if already a member of this site)
        $membership = $this->membershipDatastore->create([
            'userId' => $user->getId(),
            'role' => $role,
            'status' => 'active',
        ]);

        // A typed-in address gets no session until its owner confirms it.
        if (!$emailConfirmed && !$this->addressIsConfirmed($user, $provisionOutcome)) {
            return $this->pendingConfirmation($user, $orgId, $role);
        }

        // Signup itself grants NOTHING. A freshly-created org has no
        // subscription, so its session is RESTRICTED (empty entitlements)
        // rather than the unrestricted default — access comes from the
        // purchase/grant flow that attaches to this account, never from the
        // act of creating an org. Where no entitlement authority is
        // configured (local dev, tests) enforcement resolves to null =
        // unrestricted and this catch never fires, so those environments are
        // unchanged.
        try {
            $entitlements = $this->entitlementsForRole($user->getEmail(), $membership->getRole());
        } catch (EntitlementException $e) {
            $entitlements = [];
        }

        return $this->buildTokenResponse($user, $orgId, $membership->getRole(), $entitlements);
    }

    /**
     * Creates the local account and membership for a person whose identity
     * the identity authority has already confirmed and holds an account for,
     * such as an invited person who signed in with Google. Same result as
     * {@see register()}, without a password: none is stored locally, and
     * the identity authority's account is the caller's job.
     *
     * The caller must have proved who the person is. This method does not.
     *
     * @param string $email
     * @param int $orgId
     * @param string $role
     * @return array{accessToken: string, refreshToken: string, user: array<string, mixed>}
     * @throws DuplicateEntryException If the account already has a membership in this org,
     *                                   or another account's address only looks like this one.
     * @throws DatastoreErrorException
     *
     * @see \Siren\Users\Service\Services\ExternalSignInService::register
     */
    public function registerVerifiedIdentity(string $email, int $orgId, string $role): array
    {
        try {
            $user = $this->userDatastore->getByEmail($email);
        } catch (RecordNotFoundException $e) {
            $this->refuseLookAlike($email);

            $created = $this->userDatastore->create([
                'email' => $email,
                'passwordHash' => '',
                'status' => 'active',
            ]);

            if (!$created instanceof User) {
                throw new DatastoreErrorException('Failed to create the user account.');
            }

            $user = $created;
        }

        $membership = $this->membershipDatastore->create([
            'userId' => $user->getId(),
            'role' => $role,
            'status' => 'active',
        ]);

        if (!$membership instanceof Membership) {
            throw new DatastoreErrorException('Failed to create the membership.');
        }

        // Same rule as register(): joining grants nothing by itself.
        try {
            $entitlements = $this->entitlementsForRole($user->getEmail(), $membership->getRole());
        } catch (EntitlementException $e) {
            $entitlements = [];
        }

        return $this->buildTokenResponse($user, $orgId, $membership->getRole(), $entitlements);
    }

    /**
     * Ensures an account exists for a provisioning-authenticated caller,
     * idempotently: identity in the authority, local user, and membership are
     * each get-or-created, so a retry after a partial failure COMPLETES the
     * account instead of stranding it.
     *
     * This differs from {@see register} in one deliberate way: it never
     * verifies the password. Provisioning callers (the provisioning engine,
     * demo→SaaS) authenticate with the shared provisioning secret and send a
     * throwaway password the customer never sees — their real password lives
     * in the identity authority and is set through its own flow. Verifying the
     * throwaway against Zitadel would reject every retry and every returning
     * customer, which is exactly the failure mode that stranded org-without-user
     * accounts in production.
     *
     * The identity authority is still asserted FIRST (idempotent: AlreadyExists
     * proceeds) so a local user is never created that could not log in.
     *
     * A purchase only names an address, so the result carries a session only
     * when the address is already confirmed. Otherwise it has no tokens and
     * says `emailConfirmationRequired`, and the owner gets the plan once they
     * confirm the address at their first sign-in.
     *
     * @param string $email
     * @param string $password Throwaway; seeds the identity/local hash on first creation only.
     * @param int $orgId
     * @param string $role
     * @return array{accessToken?: string, refreshToken?: string, user: array<string, mixed>, emailConfirmationRequired?: true}
     * @throws ProvisioningException When the identity authority is unavailable.
     * @throws DuplicateEntryException When another account's address only looks like this one.
     * @throws DatastoreErrorException
     */
    public function provisionAccount(string $email, string $password, int $orgId, string $role = 'admin'): array
    {
        // Before the identity authority creates anything, as register() does.
        $this->refuseAddressOfAnotherAccount($email);

        $provision = $this->identityProvisioner->provisionUser($email, $password);
        if (!$provision->canProceed()) {
            throw new ProvisioningException();
        }

        try {
            $user = $this->userDatastore->getByEmail($email);
        } catch (RecordNotFoundException $e) {
            $this->refuseLookAlike($email);

            try {
                $created = $this->userDatastore->create([
                    'email' => $email,
                    'passwordHash' => $this->localPasswordHash($password),
                    'status' => 'active',
                ]);
            } catch (DuplicateEntryException $e) {
                // Lost a race with a concurrent provision — the row exists now.
                $created = $this->userDatastore->getByEmail($email);
            }

            if (!$created instanceof User) {
                throw new DatastoreErrorException('Failed to create the user account.');
            }

            $user = $created;
        }

        try {
            $membership = $this->membershipDatastore->getByUserAndOrg($user->getId(), $orgId);
        } catch (RecordNotFoundException $e) {
            try {
                $this->membershipDatastore->create([
                    'userId' => $user->getId(),
                    'role' => $role,
                    'status' => 'active',
                ]);
            } catch (DuplicateEntryException $e) {
                // Lost a race with a concurrent provision — the row exists now.
            }

            // Re-read through the typed lookup so downstream gets a Membership,
            // whichever writer won.
            $membership = $this->membershipDatastore->getByUserAndOrg($user->getId(), $orgId);
        }

        if (!$this->addressIsConfirmed($user, $provision->getOutcome())) {
            return [
                'user' => $this->userPayload($user, $membership->getRole()),
                'emailConfirmationRequired' => true,
            ];
        }

        return $this->buildTokenResponse($user, $orgId, $membership->getRole());
    }

    /**
     * Refuses a new account whose address the database would treat as an
     * existing account's, such as one with an accented or full-width letter
     * or a trailing space. Sign-in never finds such an account by the new
     * address, and the unique index on the address would refuse the row
     * anyway. Refusing here gives the same exception a duplicate row raises,
     * and in register() it comes before the identity authority creates
     * anything.
     *
     * @throws DuplicateEntryException
     * @throws DatastoreErrorException
     */
    protected function refuseLookAlike(string $email): void
    {
        if ($this->userDatastore->addressIsTaken($email)) {
            throw new DuplicateEntryException('Another account already uses an address the database treats as this one.');
        }
    }

    /**
     * Refuses an address that only looks like an existing account's. An
     * account with exactly this address, in any letter case, passes, so a
     * caller that creates or completes an account can run this first,
     * before anything exists to roll back.
     *
     * @throws DuplicateEntryException
     * @throws DatastoreErrorException
     */
    public function refuseAddressOfAnotherAccount(string $email): void
    {
        if (!$this->userDatastore->addressIsTaken($email)) {
            return;
        }

        try {
            $this->userDatastore->getByEmail($email);
        } catch (RecordNotFoundException $e) {
            throw new DuplicateEntryException('Another account already uses an address the database treats as this one.', 0, $e);
        }
    }

    /**
     * The address a confirmation token was issued for, so a caller can count
     * attempts against that account before trying a code.
     *
     * @throws InvalidCredentialsException When the token is not a live confirmation token.
     * @throws DatastoreErrorException
     */
    public function confirmationEmail(string $confirmationToken): string
    {
        return $this->decodeConfirmationToken($confirmationToken)['user']->getEmail();
    }

    /**
     * Emails a new confirmation code to the account a confirmation token was
     * issued for. The new code replaces the earlier one.
     *
     * @return bool True when a code was sent, false when the address is
     *              already confirmed and nothing needed sending.
     * @throws InvalidCredentialsException When the token is not a live confirmation token.
     * @throws ProvisioningException When the identity authority could not send it.
     * @throws DatastoreErrorException
     */
    public function sendEmailConfirmationCode(string $confirmationToken): bool
    {
        $user = $this->decodeConfirmationToken($confirmationToken)['user'];
        $result = $this->identityProvisioner->sendEmailConfirmationCode($user->getEmail());

        return match ($result->getOutcome()) {
            EmailConfirmationOutcome::Sent => true,
            EmailConfirmationOutcome::Confirmed => false,
            default => throw new ProvisioningException('We could not send a code right now. Please try again shortly.'),
        };
    }

    /**
     * Confirms the address of the account a confirmation token was issued
     * for, then finishes the sign-in the token stands for.
     *
     * An address already confirmed, such as through the link in the email,
     * finishes the sign-in whatever the code. The result is the same as
     * {@see login()} when the token names an org, and as {@see authenticate()}
     * when it does not.
     *
     * @return array<string, mixed>
     * @throws InvalidCredentialsException When the token is not a live confirmation token.
     * @throws InvalidConfirmationCodeException When the code is wrong, replaced, expired or spent.
     * @throws ProvisioningException When the identity authority could not be asked.
     * @throws EntitlementException When the entitlement authority is unreachable.
     * @throws DatastoreErrorException
     */
    public function confirmEmail(string $confirmationToken, string $code): array
    {
        ['user' => $user, 'orgId' => $orgId] = $this->decodeConfirmationToken($confirmationToken);

        $result = $this->identityProvisioner->confirmEmail($user->getEmail(), $code);

        if ($result->getOutcome() === EmailConfirmationOutcome::Unavailable) {
            throw new ProvisioningException('We could not check the code right now. Please try again shortly.');
        }

        if (!$result->isConfirmed()) {
            throw new InvalidConfirmationCodeException();
        }

        return $orgId !== null ? $this->completeLogin($user, $orgId) : $this->completeAuthentication($user);
    }

    /**
     * Confirms an address from the link in the confirmation email, which names
     * the identity authority's account and carries the code. Holding the code
     * proves the person reads that mail. It issues no session, because nobody
     * has given a password. The person signs in afterwards.
     *
     * @throws InvalidConfirmationCodeException When the link's code is wrong, replaced, expired or spent.
     * @throws ProvisioningException When the identity authority could not be asked.
     */
    public function confirmEmailFromLink(string $accountId, string $code): void
    {
        $result = $this->identityProvisioner->confirmEmailForAccount($accountId, $code);

        if ($result->getOutcome() === EmailConfirmationOutcome::Unavailable) {
            throw new ProvisioningException('We could not check the link right now. Please try again shortly.');
        }

        if (!$result->isConfirmed()) {
            throw new InvalidConfirmationCodeException('This link did not work. It may be out of date. Sign in and choose Send a new code.');
        }
    }

    /**
     * Refreshes an access token using a valid refresh token.
     *
     * After finding the user, looks up the membership to get the current role.
     *
     * @param string $refreshToken
     * @return array{accessToken: string, refreshToken: string, user: array}
     * @throws InvalidCredentialsException
     * @throws DatastoreErrorException
     */
    public function refreshToken(string $refreshToken): array
    {
        try {
            $payload = $this->jwtStrategy->decode($refreshToken, $this->secretProvider->getSecret());
        } catch (JwtException $e) {
            throw new InvalidCredentialsException('Invalid refresh token.');
        }

        if (($payload['type'] ?? '') !== 'refresh') {
            throw new InvalidCredentialsException('Invalid token type.');
        }

        if (isset($payload['exp']) && $payload['exp'] < time()) {
            throw new InvalidCredentialsException('Refresh token has expired.');
        }

        // A refresh token from before the account left this org stays dead,
        // even if the account has since come back.
        if ($this->sessionFloors !== null && $this->sessionFloors->refuses((int) ($payload['userId'] ?? 0), (int) ($payload['orgId'] ?? 0), (int) ($payload['iat'] ?? 0))) {
            throw new InvalidCredentialsException('Refresh token has been revoked.');
        }

        try {
            $user = $this->userDatastore->find($payload['userId']);
        } catch (RecordNotFoundException $e) {
            throw new InvalidCredentialsException('User not found.');
        }

        if ($user->getStatus() !== 'active') {
            throw new InvalidCredentialsException('Account is not active.');
        }

        try {
            $membership = $this->membershipDatastore->getByUserAndOrg($user->getId(), $payload['orgId']);
        } catch (RecordNotFoundException $e) {
            throw new InvalidCredentialsException('Membership not found.');
        }

        // A membership that was suspended or deactivated after the session
        // began must not keep renewing it. Sign-in already checks this.
        if ($membership->getStatus() !== 'active') {
            throw new InvalidCredentialsException('Membership is not active.');
        }

        // Re-resolve entitlements on every refresh so capabilities stay current
        // within the access-token lifetime and a lapsed subscription loses
        // access on the next refresh (fail-closed, like login).
        if (!$user instanceof User) {
            throw new InvalidCredentialsException('User not found.');
        }
        $entitlements = $this->entitlementsForRole($user->getEmail(), $membership->getRole());

        return $this->buildTokenResponse($user, $payload['orgId'], $membership->getRole(), $entitlements);
    }

    /**
     * The role a person holds in an org right now, read from the membership
     * and not from any token.
     *
     * A token keeps the role it was issued with for up to an hour, while
     * every request is authorized on the membership. Anything that tells the
     * dashboard what to show reads the role here, so the screens match what
     * the server will allow.
     *
     * @throws RecordNotFoundException When the person has no membership in the org.
     * @throws DatastoreErrorException
     */
    public function membershipRole(int $userId, int $orgId): string
    {
        return $this->membershipDatastore->getByUserAndOrg($userId, $orgId)->getRole();
    }

    /**
     * Decodes and validates an access token, returning the payload.
     *
     * @param string $token
     * @return array
     * @throws JwtException
     */
    public function decodeAccessToken(string $token): array
    {
        $payload = $this->jwtStrategy->decode($token, $this->secretProvider->getSecret());

        if (isset($payload['exp']) && $payload['exp'] < time()) {
            throw new JwtException('Token has expired.');
        }

        if (($payload['type'] ?? '') !== 'access') {
            throw new JwtException('Invalid token type.');
        }

        // A token issued before the platform manager rename carries the old
        // role claim until it expires. Readers of the claim see the new name.
        if (isset($payload['role']) && is_string($payload['role'])) {
            $payload['role'] = Roles::normalize($payload['role']);
        }

        return $payload;
    }

    /**
     * Decodes and validates a refresh token, returning the payload.
     *
     * @param string $token
     * @return array
     * @throws JwtException
     */
    public function decodeRefreshToken(string $token): array
    {
        $payload = $this->jwtStrategy->decode($token, $this->secretProvider->getSecret());

        if (isset($payload['exp']) && $payload['exp'] < time()) {
            throw new JwtException('Refresh token has expired.');
        }

        if (($payload['type'] ?? '') !== 'refresh') {
            throw new JwtException('Invalid token type.');
        }

        return $payload;
    }

    /**
     * Authenticates a user by email and password without requiring an org context.
     *
     * If the user has exactly one active membership, tokens are returned immediately.
     * If multiple active memberships exist, a verification token is returned instead
     * so the user can select an org via the select-org endpoint.
     *
     * @param string $email
     * @param string $password
     * @return array
     * @throws InvalidCredentialsException
     * @throws DatastoreErrorException
     *
     * @see \Siren\Users\Service\Rest\Login
     * @see \Siren\Users\Service\Rest\SelectOrg
     */
    public function authenticate(string $email, string $password): array
    {
        try {
            $user = $this->userDatastore->getByEmail($email);
        } catch (RecordNotFoundException $e) {
            throw new InvalidCredentialsException();
        }

        $this->verifyIdentity($user, $password);
        $this->requireConfirmedEmail($user, null);

        return $this->completeAuthentication($user);
    }

    /**
     * Signs in a person whose identity the identity authority has already
     * confirmed, such as through Google, without an org chosen yet. Same
     * result and refusals as {@see authenticate()} after its credential check.
     *
     * The caller must have proved who the person is. This method does not.
     *
     * @param string $email The address the identity authority confirmed.
     * @return array<string, mixed>
     * @throws InvalidCredentialsException When there is no account for the address.
     * @throws DatastoreErrorException
     *
     * @see \Siren\Users\Service\Services\ExternalSignInService
     */
    public function authenticateVerifiedIdentity(string $email): array
    {
        try {
            $user = $this->userDatastore->getByEmail($email);
        } catch (RecordNotFoundException $e) {
            throw new InvalidCredentialsException();
        }

        return $this->completeAuthentication($user);
    }

    /**
     * Everything {@see authenticate()} does once the person's identity is confirmed.
     *
     * @return array<string, mixed>
     * @throws DatastoreErrorException
     */
    protected function completeAuthentication(User $user): array
    {
        if ($user->getStatus() !== 'active') {
            throw new SignInRefusedException('Account is not active.', SignInRefusedException::REASON_ACCOUNT_NOT_ACTIVE);
        }

        // Synchronous, so a listener's effects are visible to the membership
        // list below. Nothing here links collaborators: an account's address
        // proves nothing (see UserAuthenticated).
        $this->events->broadcast(new UserAuthenticated($user->getId(), $user->getEmail()));

        $allMemberships = $this->membershipDatastore->getByUser($user->getId());

        $activeMemberships = Arr::filter($allMemberships, function ($membership) {
            return $membership->getStatus() === 'active';
        });

        if (empty($activeMemberships)) {
            throw new SignInRefusedException('No active memberships.', SignInRefusedException::REASON_NO_MEMBERSHIP);
        }

        // The subscription gate is for org seats. A person whose ONLY ties
        // are collaborator memberships isn't a seat anywhere — blocking them
        // for lacking a subscription would lock every collaborator out of
        // the portal. Anyone holding at least one seat still passes the
        // account-level gate here; org selection re-checks per selected role.
        $onlyCollaborator = Arr::filter($activeMemberships, function ($membership) {
            return $membership->getRole() !== Roles::Collaborator;
        }) === [];

        $accountEntitlements = $onlyCollaborator ? null : $this->enforceEntitlement($user->getEmail());

        $membershipsData = $this->buildMembershipsList($activeMemberships);

        if (count($activeMemberships) === 1) {
            $membership = reset($activeMemberships);
            // Reuse the account-level result rather than re-querying the
            // authority; a collaborator membership is restricted regardless.
            $entitlements = $membership->getRole() === Roles::Collaborator ? [] : $accountEntitlements;
            $tokens = $this->buildTokenResponse($user, $membership->getOrgId(), $membership->getRole(), $entitlements);
            $tokens['memberships'] = $membershipsData;
            return $tokens;
        }

        return [
            'verificationToken' => $this->buildVerificationToken($user),
            'user' => [
                'id' => $user->getId(),
                'email' => $user->getEmail(),
                'status' => $user->getStatus(),
            ],
            'memberships' => $membershipsData,
        ];
    }

    /**
     * Completes org selection after phase-1 authentication.
     *
     * Validates the verification token and issues access/refresh tokens
     * scoped to the selected org.
     *
     * @param string $verificationToken
     * @param int $orgId
     * @return array{accessToken: string, refreshToken: string, user: array}
     * @throws InvalidCredentialsException
     * @throws DatastoreErrorException
     *
     * @see \Siren\Users\Service\Services\AuthService::authenticate
     */
    public function selectOrg(string $verificationToken, int $orgId): array
    {
        try {
            $payload = $this->jwtStrategy->decode($verificationToken, $this->secretProvider->getSecret());
        } catch (JwtException $e) {
            throw new InvalidCredentialsException('Invalid verification token.');
        }

        if (($payload['type'] ?? '') !== 'verification') {
            throw new InvalidCredentialsException('Invalid token type.');
        }

        if (isset($payload['exp']) && $payload['exp'] < time()) {
            throw new InvalidCredentialsException('Verification token has expired.');
        }

        $userId = $payload['userId'] ?? null;
        if (!$userId) {
            throw new InvalidCredentialsException('Invalid verification token.');
        }

        return $this->resolveOrgForUser((int) $userId, $orgId);
    }

    /**
     * Switches the authenticated user to a different org.
     *
     * Verifies the user has an active membership for the target org
     * and issues new tokens scoped to it.
     *
     * @param int $userId
     * @param int $orgId
     * @return array{accessToken: string, refreshToken: string, user: array}
     * @throws InvalidCredentialsException
     * @throws DatastoreErrorException
     */
    public function switchOrg(int $userId, int $orgId): array
    {
        return $this->resolveOrgForUser($userId, $orgId);
    }

    /**
     * Gets all active memberships for a user with org details.
     *
     * @param int $userId
     * @return array
     * @throws DatastoreErrorException
     */
    public function getMembershipsForUser(int $userId): array
    {
        $allMemberships = $this->membershipDatastore->getByUser($userId);

        $activeMemberships = Arr::filter($allMemberships, function ($membership) {
            return $membership->getStatus() === 'active';
        });

        return $this->buildMembershipsList($activeMemberships);
    }

    /**
     * Looks up a user by ID and verifies they have an active membership for the given org.
     * Returns token response on success.
     *
     * @param int $userId
     * @param int $orgId
     * @return array{accessToken: string, refreshToken: string, user: array}
     * @throws InvalidCredentialsException
     * @throws DatastoreErrorException
     */
    protected function resolveOrgForUser(int $userId, int $orgId): array
    {
        try {
            $user = $this->userDatastore->find($userId);
        } catch (RecordNotFoundException $e) {
            throw new InvalidCredentialsException('User not found.');
        }

        if ($user->getStatus() !== 'active') {
            throw new InvalidCredentialsException('Account is not active.');
        }

        try {
            $membership = $this->membershipDatastore->getByUserAndOrg($userId, $orgId);
        } catch (RecordNotFoundException $e) {
            throw new InvalidCredentialsException('No membership for this organization.');
        }

        if ($membership->getStatus() !== 'active') {
            throw new InvalidCredentialsException('Membership is not active.');
        }

        // Re-resolve entitlements so the org-scoped token carries current
        // capabilities and a lapsed subscription cannot be selected into.
        if (!$user instanceof User) {
            throw new InvalidCredentialsException('User not found.');
        }
        $entitlements = $this->entitlementsForRole($user->getEmail(), $membership->getRole());

        return $this->buildTokenResponse($user, $orgId, $membership->getRole(), $entitlements);
    }

    /**
     * Builds a short-lived verification token for multi-org login flow.
     *
     * @param User $user
     * @return string
     *
     * @see \Siren\Users\Service\Services\AuthService::selectOrg
     */
    protected function buildVerificationToken(User $user): string
    {
        $now = time();

        return $this->jwtStrategy->encode([
            'type' => 'verification',
            'jti' => bin2hex(random_bytes(16)),
            'userId' => $user->getId(),
            'iat' => $now,
            'exp' => $now + self::VERIFICATION_TOKEN_TTL,
        ], $this->secretProvider->getSecret());
    }

    /**
     * Builds the short-lived token that sends and checks email confirmation
     * codes for one account. Minted only after its password was verified or
     * set, so holding it stands in for the password until the address is
     * confirmed.
     *
     * @param User $user
     * @param int|null $orgId The org the sign-in asked for, finished after confirming.
     * @return string
     */
    protected function buildConfirmationToken(User $user, ?int $orgId): string
    {
        $now = time();
        $claims = [
            'type' => 'email_confirmation',
            'jti' => bin2hex(random_bytes(16)),
            'userId' => $user->getId(),
            'iat' => $now,
            'exp' => $now + self::CONFIRMATION_TOKEN_TTL,
        ];

        if ($orgId !== null) {
            $claims['orgId'] = $orgId;
        }

        return $this->jwtStrategy->encode($claims, $this->secretProvider->getSecret());
    }

    /**
     * Reads a confirmation token back.
     *
     * @return array{user: User, orgId: int|null}
     * @throws InvalidCredentialsException When the token is not a live confirmation token.
     * @throws DatastoreErrorException
     */
    protected function decodeConfirmationToken(string $confirmationToken): array
    {
        $expired = 'This sign-in has expired. Sign in again to confirm your email.';

        try {
            $payload = $this->jwtStrategy->decode($confirmationToken, $this->secretProvider->getSecret());
        } catch (JwtException $e) {
            throw new InvalidCredentialsException(\esc_html($expired));
        }

        if (($payload['type'] ?? '') !== 'email_confirmation' || (isset($payload['exp']) && $payload['exp'] < time())) {
            throw new InvalidCredentialsException(\esc_html($expired));
        }

        try {
            $user = $this->userDatastore->find((int) ($payload['userId'] ?? 0));
        } catch (RecordNotFoundException $e) {
            throw new InvalidCredentialsException(\esc_html($expired));
        }

        if (!$user instanceof User) {
            throw new InvalidCredentialsException(\esc_html($expired));
        }

        $orgId = $payload['orgId'] ?? null;

        return ['user' => $user, 'orgId' => is_numeric($orgId) ? (int) $orgId : null];
    }

    /**
     * Builds the memberships array with org details for API responses.
     *
     * @param \Siren\Memberships\Core\Models\Membership[] $memberships
     * @return array
     */
    protected function buildMembershipsList(array $memberships): array
    {
        $result = [];

        foreach ($memberships as $membership) {
            try {
                $org = $this->orgDatastore->find($membership->getOrgId());
                $result[] = [
                    'orgId' => $org->getId(),
                    'orgName' => $org->getName(),
                    'orgSlug' => $org->getSlug(),
                    'role' => $membership->getRole(),
                ];
            } catch (RecordNotFoundException $e) {
                // Skip memberships for deleted orgs
                continue;
            }
        }

        return $result;
    }

    /**
     * Builds the token response array for a user.
     *
     * @param User $user
     * @param int $orgId
     * @param string $role The membership role for this site.
     * @param string[]|null $entitlements Granular capability tokens to carry on
     *        the access token, or null to omit the claim (unrestricted session).
     * @return array{accessToken: string, refreshToken: string, user: array}
     */
    protected function buildTokenResponse(User $user, int $orgId, string $role, ?array $entitlements = null): array
    {
        $now = time();

        $accessClaims = [
            'type' => 'access',
            'jti' => bin2hex(random_bytes(16)),
            'userId' => $user->getId(),
            'orgId' => $orgId,
            'role' => $role,
            'iat' => $now,
            'exp' => $now + self::TOKEN_TTL,
        ];

        // Only authoritative entitlement sources attach the claim; its absence
        // means "unrestricted", so dev/test/WordPress sessions are unchanged.
        if ($entitlements !== null) {
            $accessClaims['entitlements'] = array_values($entitlements);
        }

        $accessToken = $this->jwtStrategy->encode($accessClaims, $this->secretProvider->getSecret());

        $refreshToken = $this->jwtStrategy->encode([
            'type' => 'refresh',
            'jti' => bin2hex(random_bytes(16)),
            'userId' => $user->getId(),
            'orgId' => $orgId,
            'iat' => $now,
            'exp' => $now + self::REFRESH_TOKEN_TTL,
        ], $this->secretProvider->getSecret());

        return [
            'accessToken' => $accessToken,
            'refreshToken' => $refreshToken,
            'user' => $this->userPayload($user, $role),
        ];
    }

    /**
     * The account as auth responses describe it.
     *
     * @return array{id: int, email: string, role: string, status: string}
     */
    protected function userPayload(User $user, string $role): array
    {
        return [
            'id' => $user->getId(),
            'email' => $user->getEmail(),
            'role' => $role,
            'status' => $user->getStatus(),
        ];
    }
}
