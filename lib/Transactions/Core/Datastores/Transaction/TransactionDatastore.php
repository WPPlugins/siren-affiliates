<?php
namespace Siren\Transactions\Core\Datastores\Transaction;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore as TransactionDatastoreInterface;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastoreHandler;
use Siren\Transactions\Core\Models\Transaction;

class TransactionDatastore implements TransactionDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(
        TransactionDatastoreHandler $datastoreHandler
    )
    {
        $this->datastoreHandler = $datastoreHandler;
    }

    /**
     * @param int $conversionId
     * @return Transaction
     * @throws RecordNotFoundException|DatastoreErrorException
     */
    public function getByConversionId(int $conversionId): Transaction
    {
        /** @var Transaction $result */
        $result = $this->datastoreHandler->findBy('ConversionId',$conversionId);

        return $result;
    }
}