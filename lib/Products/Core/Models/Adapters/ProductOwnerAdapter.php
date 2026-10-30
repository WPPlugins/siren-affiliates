<?php

namespace Siren\Products\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Products\Core\Models\ProductOwner;

/**
 * @implements ModelAdapter<ProductOwner>
 */
class ProductOwnerAdapter implements ModelAdapter
{
    public function __construct(
        protected DateFormatterService $dateFormatter
    ) {
    }

    /**
     * @param ProductOwner $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'productId' => $model->getProductId(),
            'collaboratorId' => $model->getCollaboratorId(),
            'dateCreated' => $this->dateFormatter->getDateStringOrNull($model->getCreatedDate()),
        ];
    }

    /**
     * @param array<string, mixed> $array
     * @return ProductOwner
     */
    public function toModel(array $array): DataModel
    {
        return new ProductOwner(
            (int) (Arr::get($array, 'id') ?? 0),
            (int) (Arr::get($array, 'productId') ?? 0),
            (int) (Arr::get($array, 'collaboratorId') ?? 0),
            $this->dateFormatter->getDateTimeOrNull(Arr::get($array, 'dateCreated'))
        );
    }
}
