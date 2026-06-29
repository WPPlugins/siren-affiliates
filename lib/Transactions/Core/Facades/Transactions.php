<?php

namespace Siren\Transactions\Core\Facades;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Database\Traits\WithModelAdapterFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyFacadeMethods;
use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Models\Adapters\TransactionAdapter;
use Siren\Transactions\Core\Models\Transaction;

/**
 * Facade for TransactionDatastore.
 *
 * Provides a public static interface to the Transaction datastore for managing
 * transaction records (orders, purchases, etc.).
 *
 * @method static TransactionDatastore getContainedInstance() Gets the underlying datastore instance
 * @method static void update(array $args) Updates a transaction record
 * @method static void create(array $args) Creates a new transaction record
 * @method static array getDataFromModel(Transaction $model) Converts model to array
 * @method static Transaction buildModelFromArray(array $data) Builds model from array
 * @method static Transaction getById(int $id) Gets transaction by ID
 * @method static int countAndWhere(array $args) Counts records matching criteria
 * @method static Transaction[] andWhere(array $args) Queries records matching criteria
 *
 * @package Siren\Transactions\Core\Facades
 *
 * To extend this facade, bind your custom implementation to TransactionDatastore in the DI container.
 */
class Transactions extends Facade
{
    use WithDatastoreFacadeMethods;
    use WithDatastorePrimaryKeyFacadeMethods;
    use WithModelAdapterFacadeMethods;
    use WithInstance;

    /** @inheritDoc */
    protected function getModelAdapterInstance(): string
    {
        return TransactionAdapter::class;
    }

    /** @inheritDoc */
    protected function abstractInstance(): string
    {
        return TransactionDatastore::class;
    }

    /**
     * @param int $conversionId
     * @return Transaction
     * @throws RecordNotFoundException
     */
    public static function getByConversionId(int $conversionId): Transaction
    {
        return static::instance()->getContainedInstance()->getByConversionId($conversionId);
    }
}