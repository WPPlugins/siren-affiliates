<?php

namespace Siren\TermsAcceptances\Core\Datastores\TermsAcceptance\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\TermsAcceptances\Core\Models\TermsAcceptance;

interface TermsAcceptanceDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * Every acceptance recorded for an organization, oldest first.
     *
     * @return list<TermsAcceptance>
     * @throws DatastoreErrorException
     */
    public function getByOrg(int $orgId): array;
}
