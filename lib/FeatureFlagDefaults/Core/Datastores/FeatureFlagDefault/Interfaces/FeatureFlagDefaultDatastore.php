<?php

namespace Siren\FeatureFlagDefaults\Core\Datastores\FeatureFlagDefault\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\FeatureFlagDefaults\Core\Models\FeatureFlagDefault;

interface FeatureFlagDefaultDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * Every flag the platform turns on for new orgs.
     *
     * @return list<FeatureFlagDefault>
     * @throws DatastoreErrorException
     */
    public function all(): array;

    /**
     * The row for one flag, or null when it is off for new orgs.
     *
     * @throws DatastoreErrorException
     */
    public function findByFlag(string $flag): ?FeatureFlagDefault;
}
