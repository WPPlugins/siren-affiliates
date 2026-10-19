<?php

namespace Siren\Collaborators\Core\Interfaces;

/**
 * The distributor membership rows a released Lite build left on a store,
 * read where the edition no longer ships distributors.
 *
 * @see \Siren\Collaborators\Database\Service\Datastores\ReleasedDistributorMemberships\ReleasedDistributorMembershipsTable
 */
interface ReleasedDistributorMemberships
{
    /**
     * Removes the collaborator's rows, if the store has the table at all.
     *
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException When the rows could not be removed.
     */
    public function removeFor(int $collaboratorId): void;
}
