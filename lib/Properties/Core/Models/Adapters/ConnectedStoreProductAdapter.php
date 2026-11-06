<?php

namespace Siren\Properties\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Properties\Core\Models\ConnectedStoreProduct;

/**
 * @implements ModelAdapter<ConnectedStoreProduct>
 */
class ConnectedStoreProductAdapter implements ModelAdapter
{
    public function __construct(protected DateFormatterService $dateFormatterService)
    {
    }

    /**
     * @param ConnectedStoreProduct $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'propertyId' => $model->getPropertyId(),
            'platform' => $model->getPlatform(),
            'externalId' => $model->getExternalId(),
            'parentExternalId' => $model->getParentExternalId(),
            'name' => $model->getName(),
            'sku' => $model->getSku(),
            'productType' => $model->getProductType(),
            'status' => $model->getStatus(),
            'editUrl' => $model->getEditUrl(),
            'syncedAt' => $this->dateFormatterService->getDateStringOrNull($model->getSyncedAt()),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
            'dateModified' => $this->dateFormatterService->getDateStringOrNull($model->getModifiedDate()),
        ];
    }

    /**
     * @param array<string, mixed> $array
     */
    public function toModel(array $array): DataModel
    {
        $text = static fn(string $key): ?string => Arr::get($array, $key) === null ? null : (string) Arr::get($array, $key);

        return new ConnectedStoreProduct(
            (int) Arr::get($array, 'id'),
            (int) Arr::get($array, 'propertyId'),
            (string) Arr::get($array, 'platform'),
            (string) Arr::get($array, 'externalId'),
            (string) Arr::get($array, 'name'),
            $text('sku'),
            $text('productType'),
            $text('status'),
            $text('editUrl'),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'syncedAt')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateCreated')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateModified')),
            $text('parentExternalId'),
        );
    }
}
