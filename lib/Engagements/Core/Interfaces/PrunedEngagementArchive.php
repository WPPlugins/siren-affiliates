<?php

namespace Siren\Engagements\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Keeps what a build needs of engagements the pruner is about to delete.
 *
 * Siren Cloud keeps a row of IDs for each, so a rebuild of its analytics can
 * still count them. WordPress keeps nothing.
 */
interface PrunedEngagementArchive
{
    /**
     * Archives the given engagements. A call that throws means nothing may be
     * deleted, since the engagements would then be lost for good.
     *
     * @param int[] $engagementIds
     * @throws DatastoreErrorException
     */
    public function archive(array $engagementIds): void;
}
