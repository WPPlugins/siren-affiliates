<?php

namespace Siren\SignupConversions\Core\Datastores\SignupConversion\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\SignupConversions\Core\Models\SignupConversion;

interface SignupConversionDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * The founder's signup that has not been claimed yet, if there is one.
     *
     * @throws DatastoreErrorException
     */
    public function findUnclaimedForUser(int $userId): ?SignupConversion;
}
