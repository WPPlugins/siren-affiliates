<?php

namespace Siren\Obligations\Core\Datastores\Obligation\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Obligations\Core\Models\Obligation;

interface ObligationDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * Gets the obligation based on the Conversion ID.
     *
     * @param int $conversionId
     * @return Obligation
     * @throws RecordNotFoundException|DatastoreErrorException
     */
    public function getByConversionId(int $conversionId): Obligation;
}