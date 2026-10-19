<?php

namespace Siren\Engagements\Core\Datastores\Engagement\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Engagements\Core\Models\Engagement;

/**
 * Stores engagements. The engagement datastore reads an opportunity's active
 * bindings and one collaborator's active engagement through these two
 * methods, so every handler, the database one and a connected site's Cloud
 * one, must answer them.
 */
interface EngagementDatastoreHandler extends Datastore, DatastoreHasWhere, DatastoreHasCounts
{
    /**
     * The active engagements binding an opportunity to a program.
     *
     * @return Engagement[]
     * @throws DatastoreErrorException
     */
    public function getBindings(int $opportunityId, int $programId, string $orderBy = 'dateCreated', string $order = 'ASC', ?int $limit = null): array;

    /**
     * The active engagement of one collaborator in one program for one
     * opportunity.
     *
     * @throws RecordNotFoundException When there is none.
     * @throws DatastoreErrorException
     */
    public function getActiveEngagement(int $collaboratorId, int $programId, int $opportunityId): Engagement;
}
