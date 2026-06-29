<?php

namespace Siren\Transactions\Core\Facades;

use Siren\Vendor\PHPNomad\Database\Traits\WithModelAdapterFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyFacadeMethods;
use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore;
use Siren\Transactions\Core\Models\Adapters\TransactionDetailAdapter;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Transactions\Core\Models\TransactionDetail;

/**
 * Facade for TransactionDetailDatastore.
 *
 * Provides a public static interface to the TransactionDetail datastore for managing
 * individual line items within transactions.
 *
 * @method static TransactionDetailDatastore getContainedInstance() Gets the underlying datastore instance
 * @method static void update(array $args) Updates a transaction detail record
 * @method static void create(array $args) Creates a new transaction detail record
 * @method static array getDataFromModel(TransactionDetail $model) Converts model to array
 * @method static TransactionDetail buildModelFromArray(array $data) Builds model from array
 * @method static TransactionDetail getById(int $id) Gets transaction detail by ID
 * @method static int countAndWhere(array $args) Counts records matching criteria
 * @method static TransactionDetail[] andWhere(array $args) Queries records matching criteria
 *
 * @package Siren\Transactions\Core\Facades
 *
 * To extend this facade, bind your custom implementation to TransactionDetailDatastore in the DI container.
 */
class TransactionDetails extends Facade
{
    use WithDatastoreFacadeMethods;
    use WithDatastorePrimaryKeyFacadeMethods;
    use WithModelAdapterFacadeMethods;
    use WithInstance;

    /** @inheritDoc */
    protected function getModelAdapterInstance(): string
    {
        return TransactionDetailAdapter::class;
    }

    /** @inheritDoc */
    protected function abstractInstance(): string
    {
        return TransactionDetailDatastore::class;
    }

    /**
     * @param int $transactionId
     * @return TransactionDetail[]
     * @throws DatastoreErrorException
     */
    public static function getDetailsForTransactionId(int $transactionId): array
    {
        return static::instance()->getContainedInstance()->getDetailsForTransactionId($transactionId);
    }
}