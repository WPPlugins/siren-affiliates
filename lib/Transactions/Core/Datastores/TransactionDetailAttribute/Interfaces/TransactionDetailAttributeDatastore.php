<?php

namespace Siren\Transactions\Core\Datastores\TransactionDetailAttribute\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Transactions\Core\Models\TransactionDetailAttribute;

interface TransactionDetailAttributeDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * Gets the specified transaction attribute value, or the $default value if it does not exist.
     *
     * @param int $transactionDetailId
     * @param string $key
     * @param null $default
     * @return mixed
     * @throws DatastoreErrorException
     */
    public function getAttributeValue(int $transactionDetailId, string $key, $default = null);

    /**
     * Gets the specified transaction attribute, or the $default value if it does not exist.
     *
     * @param int $transactionDetailId
     * @param string $key
     * @return TransactionDetailAttribute
     * @throws DatastoreErrorException
     * @throws RecordNotFoundException
     */
    public function getAttribute(int $transactionDetailId, string $key);
}