<?php

namespace Siren\Collaborators\Core\Datastores\CollaboratorFields\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

/**
 * Stores the custom fields a merchant keeps about each collaborator, one
 * row per collaborator and key.
 *
 * Read and write them through
 * {@see \Siren\Collaborators\Core\Services\CollaboratorFields}, which keeps
 * the rules for keys and values.
 *
 * @see \Siren\Collaborators\Core\Models\CollaboratorField
 */
interface CollaboratorFieldsDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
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
