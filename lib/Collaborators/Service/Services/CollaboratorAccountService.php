<?php

namespace Siren\Collaborators\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Models\CollaboratorLinkOutcome;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Memberships\Core\Datastores\Membership\Interfaces\MembershipDatastore;
use Siren\Memberships\Core\Enums\Roles;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\Organizations\Service\Services\OrgScope;
use Siren\Properties\Core\Interfaces\PropertyContextProvider;
use Siren\Properties\Core\Interfaces\RecordReadRestrictions;
use Siren\Utilities\Service\Services\LockService;

/**
 * Links a Siren account to collaborator records, and unlinks it.
 *
 * The link is the user-to-collaborator mapping in the collaborator's org, the
 * key every portal route resolves through. A collaborator-role membership
 * comes with it, so the person can select that org at sign-in. The email
 * address is never the key. It is only how a person proves they should get a
 * link: an invite token emailed to the address, or a single-use link Siren
 * sends to it from the portal.
 *
 * So every method here takes an account the caller has already identified,
 * and an address or a collaborator the caller has already proved the person
 * controls. Nothing here runs at sign-in. Matching the account's own address
 * at every sign-in let anyone who registered an organization under another
 * person's address take that person's collaborator records in every org.
 *
 * Two rules hold for every link. An account holds at most one collaborator in
 * an org, and a collaborator belongs to at most one account. A link that would
 * break either is refused and reported, never forced. Every link and unlink in
 * an org runs under one lock for that org ({@see LockService}, a unique-insert
 * row that works on every platform), so two requests can't both pass the
 * check and both write. The mappings table can't hold these rules as unique
 * keys: its rows serve every kind of link, and Siren Cloud's boot adds
 * columns but not indexes.
 *
 * Collaborator memberships are deliberately NOT created through
 * MembershipService. They are not seats: no roster announcement, no
 * member-management visibility, no entitlement implications.
 *
 * @see \Siren\Users\Service\Services\CollaboratorAccountLinks The flows that prove an address.
 * @see \Siren\Memberships\Core\Enums\Roles::Collaborator
 */
class CollaboratorAccountService
{
    public function __construct(
        protected CollaboratorDatastore $collaborators,
        protected MembershipDatastore $memberships,
        protected MappingDatastore $mappings,
        protected TenantContextProvider $tenantContext,
        protected LoggerStrategy $logger,
        protected LockService $locks,
        protected CollaboratorPortalAccessService $portalAccess,
        protected PropertyContextProvider $propertyContext,
    ) {
    }

    /** One lock per org serializes every link write in it. */
    protected const LOCK_KEY = 'collaborator-account-link';

    /** Long enough to outlast one link's reads and writes. */
    protected const LOCK_TTL_SECONDS = 15;

    /** How many times to try for the lock, and how long to wait between tries. */
    protected const LOCK_ATTEMPTS = 20;
    protected const LOCK_WAIT_MICROSECONDS = 100000;

    /**
     * Links every collaborator under an address the person has proved they
     * control, across every org, and never throws.
     *
     * Registration through a collaborator invite calls this: the invite token
     * proved the address, and a failed link must not cost the person the
     * account they just created. A founder who confirms their address calls
     * it too ({@see \Siren\Collaborators\Service\Listeners\LinkCollaboratorsOfConfirmedFounder}).
     * Callers that report the result to the person use {@see linkAddress()}.
     *
     * A failure is logged with the account's id in the context as `userId`,
     * here when the address lookup fails and in {@see linkHere()} when one
     * org's link fails, so an operator can say whose link is missing
     * (KB 592).
     *
     * @param int $userId The account to link to.
     * @param string $email An address the person has proved they control.
     */
    public function claimForUser(int $userId, string $email): void
    {
        try {
            $this->linkAddress($userId, $email);
        } catch (\Throwable $e) {
            $this->logger->logException(
                $e instanceof \Exception ? $e : new \Exception($e->getMessage(), (int) $e->getCode(), $e),
                'An address could not be linked to its collaborators.',
                ['userId' => $userId]
            );
        }
    }

    /**
     * Links every collaborator under an address the person has proved they
     * control, one org at a time, and reports each.
     *
     * @param int $userId The account to link to.
     * @param string $email An address the person has proved they control.
     * @return CollaboratorLinkOutcome[] One per org holding a collaborator under the address.
     * @throws DatastoreErrorException When the address lookup fails.
     */
    public function linkAddress(int $userId, string $email): array
    {
        $email = trim($email);

        if ($email === '') {
            return [];
        }

        $orgCollaborators = $this->collaborators->getOrgIdsWithCollaboratorEmail($email);

        if ($orgCollaborators === []) {
            return [];
        }

        $originalOrgId = $this->currentOrgId();
        $outcomes = [];

        try {
            foreach ($orgCollaborators as $orgId => $collaboratorId) {
                $this->switchToOrg((int) $orgId);
                $outcomes[] = $this->linkHere($userId, (int) $orgId, (int) $collaboratorId);
            }
        } finally {
            $this->restoreOrg($originalOrgId);
        }

        return $outcomes;
    }

    /**
     * Links one collaborator to an account, under its org's tenant context,
     * and restores the caller's context after.
     *
     * @param int $userId The account to link to.
     * @param int $orgId The collaborator's org.
     * @param int $collaboratorId A collaborator the person has proved is theirs.
     */
    public function linkCollaborator(int $userId, int $orgId, int $collaboratorId): CollaboratorLinkOutcome
    {
        return $this->inOrg($orgId, fn (): CollaboratorLinkOutcome => $this->linkHere($userId, $orgId, $collaboratorId));
    }

    /**
     * The collaborator an account holds in an org, or null.
     *
     * @throws DatastoreErrorException
     */
    public function linkedCollaborator(int $userId, int $orgId): ?Collaborator
    {
        return $this->inOrg($orgId, function () use ($userId): ?Collaborator {
            $collaboratorId = $this->collaboratorOf($userId);

            if ($collaboratorId === null) {
                return null;
            }

            try {
                $collaborator = $this->collaborators->find($collaboratorId);
            } catch (RecordNotFoundException $e) {
                return null;
            }

            return $collaborator instanceof Collaborator ? $collaborator : null;
        });
    }

    /**
     * Whether a collaborator in the current org is already linked to an
     * account.
     *
     * @throws DatastoreErrorException
     */
    public function hasAccount(int $collaboratorId): bool
    {
        return $this->accountOf($collaboratorId) !== null;
    }

    /**
     * Unlinks the account's collaborator in an org.
     *
     * The mapping goes, so nothing in that org resolves the account to the
     * collaborator any more. A collaborator-role membership goes with it, so
     * sessions and refresh tokens for that org stop working on their next
     * request. A seat the account holds there (admin or platform manager)
     * stays, because the link never created it.
     *
     * @return bool False when the account held no collaborator in the org.
     * @throws DatastoreErrorException
     */
    public function unlink(int $userId, int $orgId): bool
    {
        return $this->inOrg($orgId, fn (): bool => $this->locked(function () use ($userId, $orgId): bool {
            $collaboratorId = $this->collaboratorOf($userId);

            if ($collaboratorId === null) {
                return false;
            }

            $this->mappings->delete($collaboratorId, 'collaborator', $userId, 'user');

            try {
                $membership = $this->memberships->getByUserAndOrg($userId, $orgId);

                if ($membership->getRole() === Roles::Collaborator) {
                    $this->memberships->delete($membership->getId());
                }
            } catch (RecordNotFoundException $e) {
                // No membership to remove.
            }

            return true;
        }));
    }

    /**
     * Runs a link write under the current org's link lock.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     * @throws DatastoreErrorException When the lock stays busy.
     */
    protected function locked(callable $callback)
    {
        $owner = null;

        for ($attempt = 1; $attempt <= static::LOCK_ATTEMPTS && $owner === null; $attempt++) {
            $owner = $this->locks->acquire(self::LOCK_KEY, self::LOCK_TTL_SECONDS);

            if ($owner === null && $attempt < static::LOCK_ATTEMPTS) {
                usleep(static::LOCK_WAIT_MICROSECONDS);
            }
        }

        if ($owner === null) {
            throw new DatastoreErrorException('Another change to this organization\'s collaborator links is in progress. Please try again.');
        }

        try {
            return $callback();
        } finally {
            try {
                $this->locks->release(self::LOCK_KEY, $owner);
            } catch (DatastoreErrorException $e) {
                // The lock expires on its own.
                $this->logger->logException($e);
            }
        }
    }

    /**
     * Links a collaborator in the org the tenant context points at.
     *
     * A failure here costs only this org's link. It is logged with `userId`,
     * `orgId` and `collaboratorId` in the context and answered as FAILED, so
     * the rest of the orgs still link.
     */
    protected function linkHere(int $userId, int $orgId, int $collaboratorId): CollaboratorLinkOutcome
    {
        try {
            $status = $this->locked(function () use ($userId, $orgId, $collaboratorId): string {
                // A collaborator in the trash gets no portal access. Do not
                // attach the account, and suspend a sign-in it already had.
                // Restoring the collaborator reverses it on the next link.
                $collaborator = $this->collaborators->find($collaboratorId);

                // Someone only invited is not a collaborator until they
                // accept, which completes the record and links it then.
                if ($collaborator instanceof Collaborator && $collaborator->getStatus() === Collaborator::INVITED) {
                    return CollaboratorLinkOutcome::INVITED;
                }

                if ($collaborator instanceof Collaborator && $this->portalAccess->isTrashed($collaborator)) {
                    $this->portalAccess->sync($collaborator);

                    return CollaboratorLinkOutcome::TRASHED;
                }

                $status = $this->ensureMapping($userId, $collaboratorId);

                if ($status === CollaboratorLinkOutcome::LINKED || $status === CollaboratorLinkOutcome::ALREADY_LINKED) {
                    $this->ensureMembership($userId, $orgId);

                    // Reactivates a sign-in that was suspended while this
                    // collaborator sat in the trash.
                    if ($collaborator instanceof Collaborator) {
                        $this->portalAccess->sync($collaborator);
                    }
                }

                return $status;
            });

            return new CollaboratorLinkOutcome($orgId, $collaboratorId, $status);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException(
                $e,
                'A collaborator could not be linked to an account.',
                ['userId' => $userId, 'orgId' => $orgId, 'collaboratorId' => $collaboratorId]
            );

            return new CollaboratorLinkOutcome($orgId, $collaboratorId, CollaboratorLinkOutcome::FAILED);
        }
    }

    /**
     * The org the tenant context points at, or null when there is none yet.
     * During sign-in and on public routes getOrgId() throws on the SaaS.
     */
    protected function currentOrgId(): ?int
    {
        try {
            return $this->tenantContext->getOrgId();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Runs a callback under an org's tenant context, then puts back the
     * context the caller had, with no property scope left over.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function inOrg(int $orgId, callable $callback)
    {
        return (new OrgScope($this->tenantContext, $this->propertyContext))->inOrg($orgId, $callback);
    }

    /** Clears lower tenant scope before entering an org. */
    protected function switchToOrg(int $orgId): void
    {
        $this->clearPropertyContext();
        $this->tenantContext->setOrgId($orgId);
    }

    /** Restores an org, or the lack of one, without stale property scope. */
    protected function restoreOrg(?int $orgId): void
    {
        $this->clearPropertyContext();

        if ($orgId === null) {
            $this->tenantContext->clearOrgId();

            return;
        }

        $this->tenantContext->setOrgId($orgId);
    }

    /** Leaves no property authorization, filter, write scope, or read rule. */
    protected function clearPropertyContext(): void
    {
        $this->propertyContext->setWritePropertyId(null);
        $this->propertyContext->setAccessiblePropertyIds(null);
        $this->propertyContext->setSelectedPropertyId(null);
        $this->propertyContext->setReadsIncludeUnstamped(false);

        if ($this->propertyContext instanceof RecordReadRestrictions) {
            $this->propertyContext->clearReadRestrictions();
        }
    }

    /**
     * The collaborator the account holds in the current org, or null.
     *
     * @throws DatastoreErrorException
     */
    protected function collaboratorOf(int $userId): ?int
    {
        try {
            return (int) $this->mappings->getByExternalId((string) $userId, 'user', 'collaborator')->getLocalId();
        } catch (RecordNotFoundException $e) {
            return null;
        }
    }

    /**
     * The account that holds a collaborator in the current org, or null.
     *
     * @throws DatastoreErrorException
     */
    protected function accountOf(int $collaboratorId): ?int
    {
        try {
            return (int) $this->mappings->getByLocalId($collaboratorId, 'collaborator', 'user')->getExternalId();
        } catch (RecordNotFoundException $e) {
            return null;
        }
    }

    /**
     * @return string One of the {@see CollaboratorLinkOutcome} statuses.
     * @throws DatastoreErrorException
     */
    protected function ensureMapping(int $userId, int $collaboratorId): string
    {
        $held = $this->collaboratorOf($userId);

        if ($held === $collaboratorId) {
            return CollaboratorLinkOutcome::ALREADY_LINKED;
        }

        if ($held !== null) {
            return CollaboratorLinkOutcome::HAS_OTHER_COLLABORATOR;
        }

        $owner = $this->accountOf($collaboratorId);

        if ($owner !== null && $owner !== $userId) {
            return CollaboratorLinkOutcome::LINKED_TO_ANOTHER_ACCOUNT;
        }

        try {
            $this->mappings->create([
                'localId' => $collaboratorId,
                'externalId' => $userId,
                'localType' => 'collaborator',
                'externalType' => 'user',
            ]);
        } catch (DuplicateEntryException $e) {
            // A concurrent request made the same link. Same outcome.
        }

        return CollaboratorLinkOutcome::LINKED;
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function ensureMembership(int $userId, int $orgId): void
    {
        try {
            $this->memberships->getByUserAndOrg($userId, $orgId);

            return; // Any existing tie (admin, member, collaborator) stands.
        } catch (RecordNotFoundException $e) {
            // No tie yet. The expected path.
        }

        try {
            $this->memberships->create([
                'userId' => $userId,
                'orgId' => $orgId,
                'role' => Roles::Collaborator,
                'status' => 'active',
            ]);
        } catch (DuplicateEntryException $e) {
            // A concurrent request won the race. Same outcome.
        }
    }
}
