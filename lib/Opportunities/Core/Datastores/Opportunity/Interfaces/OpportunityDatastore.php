<?php

namespace Siren\Opportunities\Core\Datastores\Opportunity\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Opportunities\Core\Models\Opportunity;

interface OpportunityDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * Gets the Opportunity based on the Conversion ID.
     *
     * @param int $conversionId
     * @return Opportunity
     * @throws RecordNotFoundException
     */
    public function getByConversionId(int $conversionId): Opportunity;
}