<?php

namespace Siren\Collaborators\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;

/**
 * Says whether a collaborator can still take part in the program.
 *
 * A collaborator in the trash has status `deleted`. The row is still there so
 * it can be restored, but nothing new should be credited or paid to it until
 * it is. A collaborator that was permanently deleted has no row at all. Both
 * count as "gone" here, because both must be left out of new conversions, new
 * payouts and distribution shares.
 *
 * An inactive, pending or rejected collaborator is not gone. Those statuses
 * have their own rules elsewhere and this service does not change them.
 */
class CollaboratorAvailabilityService
{
    /**
     * The status a collaborator has while it sits in the trash.
     */
    public const TRASHED = 'deleted';

    protected CollaboratorDatastore $collaborators;

    public function __construct(CollaboratorDatastore $collaborators)
    {
        $this->collaborators = $collaborators;
    }

    /**
     * True when the collaborator is in the trash or no longer exists.
     *
     * @throws DatastoreErrorException
     */
    public function isGone(int $collaboratorId): bool
    {
        try {
            $collaborator = $this->collaborators->find($collaboratorId);
        } catch (RecordNotFoundException $e) {
            return true;
        }

        return !$collaborator instanceof Collaborator || $collaborator->getStatus() === self::TRASHED;
    }

    /**
     * Returns the ids from the list that are in the trash or no longer exist.
     *
     * Each id is looked up once, so a caller walking many records for the
     * same few collaborators does not repeat the read.
     *
     * @param int[] $collaboratorIds
     * @return int[]
     * @throws DatastoreErrorException
     */
    public function filterGone(array $collaboratorIds): array
    {
        $gone = [];
        foreach (array_unique(array_map('intval', $collaboratorIds)) as $collaboratorId) {
            if ($this->isGone($collaboratorId)) {
                $gone[] = $collaboratorId;
            }
        }

        return $gone;
    }
}
