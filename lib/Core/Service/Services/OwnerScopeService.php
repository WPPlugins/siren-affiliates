<?php

namespace Siren\Core\Service\Services;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\User;
use Siren\Vendor\PHPNomad\Auth\Models\Action;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Organizations\Core\Models\OrgWideRecords;

/**
 * Answers the one question every owner-scoped surface asks: is this session
 * allowed to see the whole org, or only the records of one collaborator?
 *
 * A grant on a domain model (Read on Obligation, Update on Collaborator) only
 * says the session may touch that KIND of record. Collaborators hold those
 * grants so the portal works, which means a model grant can never tell an
 * operator from a collaborator. The {@see OrgWideRecords} marker is that
 * distinction. A session without it is owner-bound, and every record it reads
 * or changes must belong to the collaborator the user maps to.
 *
 * Every owner check goes through here so the rule lives in one place.
 *
 * @see \Siren\Core\Service\Middlewares\RecordOwnerMiddleware
 * @see \Siren\Core\Service\Middlewares\AutoFilterByOwnerMiddleware
 */
class OwnerScopeService
{
    protected CollaboratorDatastore $collaborators;

    public function __construct(CollaboratorDatastore $collaborators)
    {
        $this->collaborators = $collaborators;
    }

    /**
     * Whether the session may see records of every collaborator in the org.
     */
    public function isOrgWide(User $user): bool
    {
        return $user->canDoAction(new Action(ActionTypes::Read, OrgWideRecords::class));
    }

    /**
     * The collaborator this session is bound to, or null when it is org-wide.
     *
     * @throws RecordNotFoundException When the session is owner-bound but the user maps to no collaborator.
     * @throws DatastoreErrorException
     */
    public function getOwnCollaboratorId(User $user): ?int
    {
        if ($this->isOrgWide($user)) {
            return null;
        }

        return (int) $this->collaborators->getCollaboratorFromUserId((int) $user->getId())->getId();
    }

    /**
     * Whether the session may read or change a record owned by the given
     * collaborator. Fails closed: any lookup problem is a refusal.
     */
    public function ownsRecordOf(User $user, ?int $collaboratorId): bool
    {
        try {
            $own = $this->getOwnCollaboratorId($user);
        } catch (RecordNotFoundException | DatastoreErrorException $e) {
            return false;
        }

        if ($own === null) {
            return true;
        }

        return $collaboratorId !== null && $own === $collaboratorId;
    }
}
