<?php

namespace Siren\Transactions\Core\Facades;

use Siren\Vendor\PHPNomad\Database\Traits\WithModelAdapterFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyFacadeMethods;
use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;
use Siren\Transactions\Core\Datastores\TransactionDetailAttribute\Interfaces\TransactionDetailAttributeDatastore;
use Siren\Transactions\Core\Models\Adapters\TransactionDetailAttributeAdapter;
use Siren\Transactions\Core\Models\TransactionDetailAttribute;

/**
 * Facade for TransactionDetailAttributeDatastore.
 *
 * Provides a public static interface to the TransactionDetailAttribute datastore for managing
 * custom attributes associated with transaction details.
 *
 * @method static TransactionDetailAttributeDatastore getContainedInstance() Gets the underlying datastore instance
 * @method static void update(array $args) Updates a transaction detail attribute record
 * @method static void create(array $args) Creates a new transaction detail attribute record
 * @method static array getDataFromModel(TransactionDetailAttribute $model) Converts model to array
 * @method static TransactionDetailAttribute buildModelFromArray(array $data) Builds model from array
 * @method static TransactionDetailAttribute getById(int $id) Gets transaction detail attribute by ID
 * @method static int countAndWhere(array $args) Counts records matching criteria
 * @method static TransactionDetailAttribute[] andWhere(array $args) Queries records matching criteria
 *
 * @package Siren\Transactions\Core\Facades
 *
 * To extend this facade, bind your custom implementation to TransactionDetailAttributeDatastore in the DI container.
 */
class TransactionDetailAttributes extends Facade
{
    use WithDatastoreFacadeMethods;
    use WithDatastorePrimaryKeyFacadeMethods;
    use WithModelAdapterFacadeMethods;
    use WithInstance;

    /**
     * Gets the specified transaction attribute value, or the $default value if it does not exist.
     *
     * @param int $transactionDetailId
     * @param string $key
     * @param mixed $default
     * @return mixed
     * @throws DatastoreErrorException
     */
    public static function getAttributeValue(int $transactionDetailId, string $key, $default = null)
    {
        return static::instance()->getContainedInstance()->getAttributeValue($transactionDetailId, $key, $default);
    }

    /**
     * Gets the specified transaction attribute.
     *
     * @param int $transactionDetailId
     * @param string $key
     * @return TransactionDetailAttribute
     * @throws DatastoreErrorException
     * @throws RecordNotFoundException
     */
    public static function getAttribute(int $transactionDetailId, string $key): TransactionDetailAttribute
    {
        return static::instance()->getContainedInstance()->getAttribute($transactionDetailId, $key);
    }

    /** @inheritDoc */
    protected function getModelAdapterInstance(): string
    {
        return TransactionDetailAttributeAdapter::class;
    }

    /** @inheritDoc */
    protected function abstractInstance(): string
    {
        return TransactionDetailAttributeDatastore::class;
    }
}
