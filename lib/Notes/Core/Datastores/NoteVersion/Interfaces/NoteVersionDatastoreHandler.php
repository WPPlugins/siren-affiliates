<?php

namespace Siren\Notes\Core\Datastores\NoteVersion\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

interface NoteVersionDatastoreHandler extends Datastore, DatastoreHasPrimaryKey, DatastoreHasWhere, DatastoreHasCounts
{
    /**
     * The distinct note ids of the versions matching the conditions, in one
     * read and without the per-record cache.
     *
     * @param array<int, array<string, mixed>> $conditions
     * @return list<int>
     * @throws DatastoreErrorException
     */
    public function noteIdsWhere(array $conditions): array;
}
