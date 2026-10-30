<?php

namespace Siren\Products\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Products\Core\Models\Product;

/**
 * @implements ModelAdapter<Product>
 */
class ProductAdapter implements ModelAdapter
{
    public function __construct(
        protected DateFormatterService $dateFormatter
    ) {
    }

    /**
     * @param Product $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'name' => $model->getName(),
            'mergedIntoId' => $model->getMergedIntoId(),
            'dateCreated' => $this->dateFormatter->getDateStringOrNull($model->getCreatedDate()),
            'dateModified' => $this->dateFormatter->getDateStringOrNull($model->getModifiedDate()),
        ];
    }

    /**
     * @param array<string, mixed> $array
     * @return Product
     */
    public function toModel(array $array): DataModel
    {
        return new Product(
            (int) (Arr::get($array, 'id') ?? 0),
            (string) (Arr::get($array, 'name') ?? ''),
            self::idOrNull(Arr::get($array, 'mergedIntoId')),
            $this->dateFormatter->getDateTimeOrNull(Arr::get($array, 'dateCreated')),
            $this->dateFormatter->getDateTimeOrNull(Arr::get($array, 'dateModified'))
        );
    }

    /**
     * A record id, or null for none. Zero is no record.
     *
     * @param mixed $value
     */
    public static function idOrNull($value): ?int
    {
        return $value === null || (int) $value === 0 ? null : (int) $value;
    }
}
