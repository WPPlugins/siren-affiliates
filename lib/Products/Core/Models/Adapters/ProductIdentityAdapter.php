<?php

namespace Siren\Products\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Products\Core\Models\ProductIdentity;
use Siren\StoreRecords\Core\Traits\MapsStoreIdentityFields;

/**
 * @implements ModelAdapter<ProductIdentity>
 */
class ProductIdentityAdapter implements ModelAdapter
{
    use MapsStoreIdentityFields;

    public function __construct(DateFormatterService $dateFormatter)
    {
        $this->dateFormatter = $dateFormatter;
    }

    /**
     * @param ProductIdentity $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            ...$this->storeIdentityToArray($model),
            'productId' => $model->getProductId(),
            'name' => $model->getName(),
            'nameKey' => $model->getNameKey(),
            'sku' => $model->getSku(),
            'lastSeenAt' => $this->dateFormatter->getDateStringOrNull($model->getLastSeenAt()),
            'parentPlatformId' => $model->getParentPlatformId(),
        ];
    }

    /**
     * @param array<string, mixed> $array
     * @return ProductIdentity
     */
    public function toModel(array $array): DataModel
    {
        $shared = $this->storeIdentityFromArray($array);

        return new ProductIdentity(
            $shared['id'],
            (int) (Arr::get($array, 'productId') ?? 0),
            (string) (Arr::get($array, 'name') ?? ''),
            (string) (Arr::get($array, 'nameKey') ?? ''),
            (string) (Arr::get($array, 'sku') ?? ''),
            $shared['propertyId'],
            $shared['integration'],
            $shared['platformId'],
            $shared['deleted'],
            $this->dateFormatter->getDateTimeOrNull(Arr::get($array, 'lastSeenAt')),
            $shared['createdDate'],
            $shared['modifiedDate'],
            Arr::get($array, 'parentPlatformId') === null ? null : (string) Arr::get($array, 'parentPlatformId')
        );
    }
}
