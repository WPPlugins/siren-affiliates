<?php

namespace Siren\Products\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Products\Core\Models\TransactionDetailProduct;

/**
 * @implements ModelAdapter<TransactionDetailProduct>
 */
class TransactionDetailProductAdapter implements ModelAdapter
{
    public function __construct(
        protected DateFormatterService $dateFormatter
    ) {
    }

    /**
     * @param TransactionDetailProduct $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'transactionDetailId' => $model->getTransactionDetailId(),
            'productId' => $model->getProductId(),
            'productIdentityId' => $model->getProductIdentityId(),
            'dateCreated' => $this->dateFormatter->getDateStringOrNull($model->getCreatedDate()),
        ];
    }

    /**
     * @param array<string, mixed> $array
     * @return TransactionDetailProduct
     */
    public function toModel(array $array): DataModel
    {
        return new TransactionDetailProduct(
            (int) (Arr::get($array, 'id') ?? 0),
            (int) (Arr::get($array, 'transactionDetailId') ?? 0),
            (int) (Arr::get($array, 'productId') ?? 0),
            ProductAdapter::idOrNull(Arr::get($array, 'productIdentityId')),
            $this->dateFormatter->getDateTimeOrNull(Arr::get($array, 'dateCreated'))
        );
    }
}
