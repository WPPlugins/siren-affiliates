<?php

namespace Siren\Transactions\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Transactions\Core\Models\TransactionDetailAttribute;

class TransactionDetailAttributeAdapter implements ModelAdapter
{
    /**
     * @param TransactionDetailAttribute $model
     * @return array {id: int, transactionDetailId: int, key: string, value: mixed}
     */
    public function toArray(DataModel $model): array
    {
        return [
            'transactionDetailId' => $model->getTransactionDetailId(),
            'detailKey' => $model->getKey(),
            'value' => $model->getValue(),
        ];
    }

    /**
     * @param $array array {id: int, transactionDetailId: int, key: string, value: mixed}
     * @return DataModel
     */
    public function toModel(array $array): DataModel
    {
        return new TransactionDetailAttribute(
            Arr::get($array, 'transactionDetailId'),
            Arr::get($array, 'detailKey'),
            Arr::get($array, 'value'),
        );
    }
}