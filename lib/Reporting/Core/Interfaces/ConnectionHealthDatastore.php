<?php

namespace Siren\Reporting\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

/**
 * What the daily check last found for each of the organization's connections.
 */
interface ConnectionHealthDatastore extends Datastore, DatastoreHasWhere, DatastoreHasPrimaryKey
{
    /**
     * Records when a connection's current break began, only if no break is
     * recorded yet. Only one of two scans that find the same break wins.
     *
     * @param int $id The record's id.
     * @param int $since When the break was found, as a Unix time.
     * @return bool Whether this call recorded the break.
     * @throws DatastoreErrorException
     */
    public function claimBreak(int $id, int $since): bool;
}
