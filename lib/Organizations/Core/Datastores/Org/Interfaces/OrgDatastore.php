<?php

namespace Siren\Organizations\Core\Datastores\Org\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Organizations\Core\Models\Org;

interface OrgDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * Gets a site by its slug.
     *
     * @param string $slug
     * @return Org
     */
    public function getBySlug(string $slug): Org;

    /**
     * Gets a site by its API key.
     *
     * @param string $apiKey
     * @return Org
     */
    public function getByApiKey(string $apiKey): Org;
}
