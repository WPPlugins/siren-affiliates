<?php

namespace Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Transactions\Core\Models\TransactionDetail;

interface TransactionDetailDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * Gets the transaction based on the Conversion ID.
     *
     * @param int $transactionId
     * @return TransactionDetail[]
     * @throws DatastoreErrorException
     */
    public function getDetailsForTransactionId(int $transactionId): array;
}