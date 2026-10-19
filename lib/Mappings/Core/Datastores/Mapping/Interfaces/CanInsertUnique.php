<?php

namespace Siren\Mappings\Core\Datastores\Mapping\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;

/**
 * A mapping handler that inserts a row and lets the database say whether it
 * is a duplicate.
 *
 * The ordinary create() looks for the row first, and that look reads the
 * shared record cache. A row another request has inserted and not yet saved
 * is already in that cache, so the look refuses the second insert at once,
 * before the first request has finished or failed. A claim needs the opposite:
 * the second insert has to wait for the first request, and then be refused if
 * that request saved its work or go through if it did not. Only the database
 * can do that, so this sends the insert straight to it and keeps the new row
 * out of the cache.
 *
 * @see \Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore::createUnique()
 */
interface CanInsertUnique
{
    /**
     * @param array<string, mixed> $attributes
     * @throws DuplicateEntryException When a unique index or the primary key refused the row.
     * @throws DatastoreErrorException
     */
    public function insertUnique(array $attributes): DataModel;
}
