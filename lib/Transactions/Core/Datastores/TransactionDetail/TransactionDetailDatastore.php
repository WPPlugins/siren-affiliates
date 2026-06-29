<?php

namespace Siren\Transactions\Core\Datastores\TransactionDetail;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore as TransactionDetailDatastoreInterface;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastoreHandler;
use Siren\Transactions\Core\Models\Transaction;

class TransactionDetailDatastore implements TransactionDetailDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(
        TransactionDetailDatastoreHandler $datastoreHandler
    )
    {
        $this->datastoreHandler = $datastoreHandler;
    }

    /** @inheritDoc */
    public function getDetailsForTransactionId(int $transactionId): array
    {
        /** @var Transaction[] $result */
        $result = $this->datastoreHandler->andWhere([
            ['column' => 'transactionId','operator' => '=', 'value' => $transactionId]
        ]);

        return $result;
    }
}