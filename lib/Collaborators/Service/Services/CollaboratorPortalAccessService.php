<?php

namespace Siren\Collaborators\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Services\CollaboratorAvailabilityService;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Memberships\Core\Datastores\Membership\Interfaces\MembershipDatastore;
use Siren\Memberships\Core\Enums\Roles;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;

/**
 * Keeps a collaborator's portal sign-in in step with their record.
 *
 * A collaborator signs in to the portal through a collaborator-role
 * membership. Moving the collaborator to the trash did not touch that
 * membership, so a trashed collaborator could still sign in and read their
 * rewards. This service suspends the membership while the collaborator is in
 * the trash and reactivates it when they are restored.
 *
 * Only a collaborator-role membership is ever changed. If the same person is
 * also an admin or a member of the org, that seat is left alone.
 *
 * It needs the memberships domain, which only the hosted app loads.
 */
class CollaboratorPortalAccessService
{
    /**
     * Membership status that lets a collaborator sign in.
     */
    public const ACTIVE = 'active';

    /**
     * Membership status while the collaborator is in the trash. Sign-in only
     * accepts `active`, so any other value keeps them out.
     */
    public const SUSPENDED = 'suspended';

    public function __construct(
        protected CollaboratorDatastore $collaborators,
        protected MembershipDatastore $memberships,
        protected MappingDatastore $mappings,
        protected TenantContextProvider $tenantContext,
        protected LoggerStrategy $logger,
    ) {
    }

    /**
     * Makes the portal membership of one collaborator match their status.
     *
     * The caller must already be in the collaborator's org. Never throws,
     * because a failed sync must not undo the status change that caused it.
     */
    public function syncForCollaboratorId(int $collaboratorId): void
    {
        try {
            $collaborator = $this->collaborators->find($collaboratorId);
        } catch (DatastoreErrorException $e) {
            // Gone for good, or unreadable. A permanently deleted
            // collaborator was trashed first, so the membership is already
            // suspended and stays that way.
            return;
        }

        if ($collaborator instanceof Collaborator) {
            $this->sync($collaborator);
        }
    }

    /**
     * Makes the portal membership of the collaborator match their status.
     */
    public function sync(Collaborator $collaborator): void
    {
        try {
            $mapping = $this->mappings->getByLocalId((int) $collaborator->getId(), 'collaborator', 'user');
            $this->syncMembership((int) $mapping->getExternalId(), $this->isTrashed($collaborator));
        } catch (RecordNotFoundException $e) {
            // Nobody has claimed this collaborator, so there is no sign-in to change.
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Whether the collaborator is in the trash and must be kept out.
     */
    public function isTrashed(Collaborator $collaborator): bool
    {
        return $collaborator->getStatus() === CollaboratorAvailabilityService::TRASHED;
    }

    /**
     * Suspends or reactivates the user's collaborator-role membership in the
     * current org. A membership with any other role is left alone.
     *
     * @throws DatastoreErrorException
     */
    public function syncMembership(int $userId, bool $trashed): void
    {
        try {
            $membership = $this->memberships->getByUserAndOrg($userId, $this->tenantContext->getOrgId());
        } catch (RecordNotFoundException $e) {
            return;
        }

        if ($membership->getRole() !== Roles::Collaborator) {
            return;
        }

        $wanted = $trashed ? self::SUSPENDED : self::ACTIVE;

        // Only move between the two states this service owns. A membership
        // someone set to another status for another reason is not touched.
        if ($membership->getStatus() === $wanted || !in_array($membership->getStatus(), [self::ACTIVE, self::SUSPENDED], true)) {
            return;
        }

        $this->memberships->update($membership->getId(), ['status' => $wanted]);
    }
}
