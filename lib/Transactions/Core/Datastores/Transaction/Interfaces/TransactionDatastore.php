<?php

namespace Siren\Transactions\Core\Datastores\Transaction\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Transactions\Core\Models\Transaction;

interface TransactionDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * Gets the transaction based on the Conversion ID.
     *
     * @param int $conversionId
     * @return Transaction
     * @throws RecordNotFoundException
     */
    public function getByConversionId(int $conversionId): Transaction;
}