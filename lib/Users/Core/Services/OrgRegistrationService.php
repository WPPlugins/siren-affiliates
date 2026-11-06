<?php

namespace Siren\Users\Core\Services;

use Siren\FeatureFlagDefaults\Core\Services\NewOrgFeatureFlags;
use Siren\Vendor\PHPNomad\Auth\Interfaces\HashStrategy;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Organizations\Core\Datastores\Org\Interfaces\OrgDatastore;
use Siren\Organizations\Core\Events\OrgCreated;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\Organizations\Core\Models\Org;
use Siren\TermsAcceptances\Core\Enums\AcceptanceContext;
use Siren\TermsAcceptances\Core\Services\TermsAcceptanceService;
use Siren\Users\Core\Datastores\User\Interfaces\UserDatastore;
use Siren\Users\Core\Events\OrgRegistered;
use Siren\Users\Core\Interfaces\OrgRegistrationPreparation;
use Siren\Core\Interfaces\UnitOfWork;
use Siren\Users\Service\Exceptions\EmailAlreadyRegisteredException;
use Siren\Users\Service\Exceptions\InvalidCredentialsException;
use Siren\Users\Service\Exceptions\ProvisioningException;
use Siren\Users\Service\Services\AuthService;

/**
 * Owns the org-creation saga behind public self-serve signup: reject a returning
 * email, mint a unique slug, create the org, point tenant context at it, register
 * its first admin through the identity authority, record that the admin accepted
 * the Terms of Service and Privacy Policy, and broadcast {@see OrgCreated}.
 *
 * The saga is compensating: the org row is persisted before its admin exists, so
 * any failure during admin registration must roll the org back — otherwise a
 * transient outage or a duplicate email would strand an empty org and squat its
 * slug. Centralizing this here keeps the decision out of the REST controller
 * (which should only translate a request into this call and map failures to HTTP)
 * and lets any other caller create an org with an admin the same way.
 *
 * Failures are signalled by exception for the boundary to map:
 * - {@see EmailAlreadyRegisteredException} -> 409 (pre-check hit, or a duplicate /
 *   credential mismatch from register(), collapsed so neither leaks the password).
 * - {@see ProvisioningException} -> 503 (identity authority unavailable; org rolled back).
 * - {@see DatastoreErrorException} -> 500 (datastore failure; org rolled back if it existed).
 *
 * @see \Siren\Users\Service\Rest\RegisterOrg
 */
class OrgRegistrationService
{
    protected OrgDatastore $orgDatastore;
    protected HashStrategy $hashStrategy;
    protected EventStrategy $eventStrategy;
    protected AuthService $authService;
    protected TenantContextProvider $tenantContext;
    protected UserDatastore $userDatastore;
    protected LoggerStrategy $logger;
    protected TermsAcceptanceService $termsAcceptances;

    public function __construct(
        OrgDatastore          $orgDatastore,
        HashStrategy          $hashStrategy,
        EventStrategy         $eventStrategy,
        AuthService           $authService,
        TenantContextProvider $tenantContext,
        UserDatastore         $userDatastore,
        LoggerStrategy        $logger,
        TermsAcceptanceService $termsAcceptances,
        protected UnitOfWork $unitOfWork,
        protected ?NewOrgFeatureFlags $newOrgFlags = null
    ) {
        $this->orgDatastore = $orgDatastore;
        $this->hashStrategy = $hashStrategy;
        $this->eventStrategy = $eventStrategy;
        $this->authService = $authService;
        $this->tenantContext = $tenantContext;
        $this->userDatastore = $userDatastore;
        $this->logger = $logger;
        $this->termsAcceptances = $termsAcceptances;
    }

    /**
     * Creates an organization and its first admin, returning the signup payload.
     *
     * Only call this once the person has agreed to the Terms of Service and
     * Privacy Policy. {@see \Siren\Users\Service\Rest\RegisterOrg} refuses a
     * request without that agreement, and this records it, whether or not the
     * address still needs confirming.
     *
     * The payload signs the admin in only when their address is already
     * confirmed. Otherwise it carries `emailConfirmationRequired` and a
     * `confirmationToken` in place of the session tokens.
     *
     * `$attribution` is what the signup form passed along from the website,
     * reduced to short strings. It rides {@see OrgRegistered} unchanged.
     *
     * With `$startWithoutPassword`, a new account takes no password, and any
     * `$password` only proves ownership of an account the identity authority
     * already holds.
     *
     * @param string|null $password Null when none was given.
     * @param array<string, string> $attribution
     * @return array{org: array{orgId: int, orgName: string, orgSlug: string, role: string}, user: array<string, mixed>, accessToken?: string, refreshToken?: string, emailConfirmationRequired?: true, confirmationToken?: string}
     * @throws EmailAlreadyRegisteredException When the email already has an account.
     * @throws ProvisioningException When the identity authority is unavailable (org rolled back).
     * @throws DatastoreErrorException On a datastore failure (org rolled back if it existed).
     */
    public function register(string $orgName, string $email, ?string $password, array $attribution = [], ?OrgRegistrationPreparation $preparation = null, bool $startWithoutPassword = false): array
    {
        // Reject a returning email BEFORE creating any org. Signup is for NEW
        // accounts. If the email already exists, register() below would treat a
        // matching password as "join a new org" and silently create an extra org
        // for the caller — so anyone with valid credentials could spin up
        // unlimited empty orgs through this public endpoint. Guarding here keeps
        // the endpoint's own "sign in instead" contract regardless of whether the
        // password matches. An address the database treats as an existing
        // account's, such as one with an accented letter, is refused the same
        // way, since sign-in would never find an account under it.
        if ($this->userDatastore->addressIsTaken($email)) {
            throw new EmailAlreadyRegisteredException();
        }

        // Declared before the try so the catch/rollback can see it even if org
        // creation (or the slug lookup preceding it) is what threw.
        $org = null;

        try {
            // Only local org creation and accepted context share a transaction.
            // Commit before identity provisioning, mail, terms or announcements.
            $create = function () use ($orgName, $preparation): Org {
                $slug = $this->uniqueSlug($orgName);

                $created = $this->orgDatastore->create([
                    'name' => $orgName,
                    'slug' => $slug,
                    'status' => 'active',
                    'apiKey' => $this->hashStrategy->generateHash(32),
                    'apiSecret' => $this->hashStrategy->generateHash(64),
                ]);

                if (!$created instanceof Org) {
                    throw new DatastoreErrorException('Failed to create the organization.');
                }

                $this->tenantContext->setOrgId($created->getId());
                // Signup preparation reads this tenant's flags. Defaults must
                // be stored before capture and before the session is decided.
                $this->newOrgFlags?->applyToCurrentOrg();
                $preparation?->prepare();
                return $created;
            };
            // Assign only after commit. A failed preparation leaves no org to
            // compensate. Later identity failures retain the established saga.
            $org = $preparation === null ? $create() : $this->unitOfWork->run($create);

            // The founder may start before confirming when the org's
            // confirmation window opens. Their session is then pending.
            $authResult = $this->authService->register($email, $password, $org->getId(), 'admin', false, true, $startWithoutPassword);

            // The admin agreed to the current Terms of Service and Privacy
            // Policy to get here. The account exists now, so a failed write is
            // logged rather than undoing the sign-up.
            $this->recordAcceptance($authResult, $org);

            $this->eventStrategy->broadcast(new OrgCreated($org));
            // The self-serve fact: OrgCreated fires on the provisioning path
            // too, so signup-only side effects (trial provisioning) key off
            // this one, which also carries the founding admin's email.
            $this->eventStrategy->broadcast(new OrgRegistered(
                $org,
                $email,
                $this->userId($authResult),
                !isset($authResult['confirmationToken']),
                $attribution,
                !isset($authResult['confirmationToken']) && !isset($authResult['emailConfirmation'])
            ));

            $payload = [
                'org' => [
                    'orgId' => $org->getId(),
                    'orgName' => $org->getName(),
                    'orgSlug' => $org->getSlug(),
                    'role' => 'admin',
                ],
                'user' => $authResult['user'],
            ];

            // The org and its admin exist either way. A typed-in address gets
            // no session until its owner confirms it with the emailed code.
            if (isset($authResult['confirmationToken'])) {
                return $payload + [
                    'emailConfirmationRequired' => true,
                    'confirmationToken' => $authResult['confirmationToken'],
                ];
            }

            $session = [
                'accessToken' => $authResult['accessToken'] ?? '',
                'refreshToken' => $authResult['refreshToken'] ?? '',
            ];

            // Signed in before confirming: how long is left to confirm.
            if (isset($authResult['emailConfirmation'])) {
                $session['emailConfirmation'] = $authResult['emailConfirmation'];
            }

            return $payload + $session;
        } catch (ProvisioningException $e) {
            // The org was already persisted above but has no admin; roll it back
            // so a transient provisioning outage doesn't strand an empty org (and
            // squat its slug) — the user can retry cleanly.
            $this->rollBackOrg($org);
            throw $e;
        } catch (DuplicateEntryException | InvalidCredentialsException $e) {
            // The email already has an account — signup can't attach a fresh org
            // to it. Both a duplicate record and a credential mismatch collapse to
            // the same outcome so we never leak whether the password was correct.
            $this->rollBackOrg($org);
            throw new EmailAlreadyRegisteredException(previous: $e);
        } catch (DatastoreErrorException $e) {
            $this->rollBackOrg($org);
            throw $e;
        }
    }

    /**
     * Records the new admin's acceptance of the Terms of Service and Privacy
     * Policy for the new org.
     *
     * @param array<string, mixed> $authResult What register() returned.
     */
    protected function recordAcceptance(array $authResult, Org $org): void
    {
        $userId = $this->userId($authResult);

        if ($userId === null) {
            $this->logger->error('Organization ' . $org->getId() . ' was created without a user id, so its terms acceptance was not recorded.');
            return;
        }

        $this->termsAcceptances->recordQuietly($userId, $org->getId(), AcceptanceContext::Signup);
    }

    /**
     * The new admin's user id from what register() returned, or null when it
     * is missing.
     *
     * @param array<string, mixed> $authResult
     */
    protected function userId(array $authResult): ?int
    {
        $user = $authResult['user'] ?? null;

        return is_array($user) && is_numeric($user['id'] ?? null) ? (int) $user['id'] : null;
    }

    /**
     * Removes an org created earlier in this saga when admin registration later
     * failed, so a failed signup leaves no orphaned org behind.
     *
     * Best-effort: the org was created moments ago and nothing references it yet,
     * so a hard delete is safe. Any failure to delete is logged and swallowed so
     * the original signup error still surfaces to the caller.
     *
     * @param Org|null $org The org to remove, or null if none was created.
     */
    protected function rollBackOrg(?Org $org): void
    {
        if ($org === null) {
            return;
        }

        try {
            $this->orgDatastore->delete($org->getId());
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Builds a URL-safe, unique org slug from the org name.
     *
     * Slugifies the name, then appends -2, -3, … until the slug is free. Falls
     * back to a random suffix if the base is empty (e.g. a name with no
     * slug-safe characters).
     *
     * @throws DatastoreErrorException
     */
    protected function uniqueSlug(string $orgName): string
    {
        $base = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($orgName)) ?? '', '-');
        if ($base === '') {
            $base = 'org-' . substr($this->hashStrategy->generateHash(8), 0, 8);
        }

        $slug = $base;
        $suffix = 1;

        while ($this->slugTaken($slug)) {
            $suffix++;
            $slug = $base . '-' . $suffix;
        }

        return $slug;
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function slugTaken(string $slug): bool
    {
        try {
            $this->orgDatastore->getBySlug($slug);
            return true;
        } catch (RecordNotFoundException $e) {
            return false;
        }
    }
}
