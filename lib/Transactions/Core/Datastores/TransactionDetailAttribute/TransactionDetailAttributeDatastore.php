<?php

namespace Siren\Transactions\Core\Datastores\TransactionDetailAttribute;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Transactions\Core\Datastores\TransactionDetailAttribute\Interfaces\TransactionDetailAttributeDatastore as TransactionDetailAttributeDatastoreInterface;
use Siren\Transactions\Core\Datastores\TransactionDetailAttribute\Interfaces\TransactionDetailAttributeDatastoreHandler;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Transactions\Core\Models\TransactionDetailAttribute;

class TransactionDetailAttributeDatastore implements TransactionDetailAttributeDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(
        TransactionDetailAttributeDatastoreHandler $datastoreHandler
    )
    {
        $this->datastoreHandler = $datastoreHandler;
    }

    /**
     * @inheritDoc
     */
    public function getAttributeValue(int $transactionDetailId, string $key, $default = null)
    {
        try {
            $attribute = $this->getAttribute($transactionDetailId, $key);

            return $attribute->getValue();
        } catch (RecordNotFoundException $e){
            return $default;
        }
    }

    /**
     * @inheritDoc
     */
    public function getAttribute(int $transactionDetailId, string $key)
    {
        /** @var TransactionDetailAttribute[] $result */
        $result = $this->datastoreHandler->andWhere([
            ['column' => 'transactionDetailId','operator' => '=', 'value' => $transactionDetailId],
            ['column' => 'detailKey','operator' => '=', 'value' => $key]
        ]);

        if(empty($result)){
            throw new RecordNotFoundException("Could not find attribute with provided detail and key.");
        }

        return Arr::get($result,0);
    }
}