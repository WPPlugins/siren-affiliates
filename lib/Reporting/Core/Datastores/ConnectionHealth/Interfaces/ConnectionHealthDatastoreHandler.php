<?php

namespace Siren\Reporting\Core\Datastores\ConnectionHealth\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

/**
 * Handler interface for the connection health records.
 */
interface ConnectionHealthDatastoreHandler extends Datastore, DatastoreHasWhere, DatastoreHasPrimaryKey
{
    /**
     * Records when a connection's current break began, only if no break is
     * recorded yet, in one conditional update. Two scans that find the same
     * break at once both call it, and only one wins.
     *
     * @param int $id The record's id.
     * @param int $since When the break was found, as a Unix time.
     * @return bool Whether this call recorded the break. False when a break was already recorded or the record is gone.
     * @throws DatastoreErrorException
     */
    public function claimBreak(int $id, int $since): bool;
}
