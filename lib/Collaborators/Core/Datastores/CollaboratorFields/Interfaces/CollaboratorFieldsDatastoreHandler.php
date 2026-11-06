<?php

namespace Siren\Collaborators\Core\Datastores\CollaboratorFields\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

/**
 * Where collaborator custom fields are stored: the database on Siren Cloud
 * and on a WordPress edition, and nowhere on a site that reads its records
 * from Siren Cloud.
 */
interface CollaboratorFieldsDatastoreHandler extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * The keys any collaborator holds, each once, in order.
     *
     * @param positive-int $limit The most keys to return.
     * @return list<string>
     * @throws DatastoreErrorException
     */
    public function keysInUse(int $limit): array;
}
