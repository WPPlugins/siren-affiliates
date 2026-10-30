<?php

namespace Siren\Customers\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Customers\Core\Models\Customer;

/**
 * @implements ModelAdapter<Customer>
 */
class CustomerAdapter implements ModelAdapter
{
    public function __construct(
        protected DateFormatterService $dateFormatter
    ) {
    }

    /**
     * @param Customer $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'mergedIntoId' => $model->getMergedIntoId(),
            'lastSeenAt' => $this->dateFormatter->getDateStringOrNull($model->getLastSeenAt()),
            'dateCreated' => $this->dateFormatter->getDateStringOrNull($model->getCreatedDate()),
            'dateModified' => $this->dateFormatter->getDateStringOrNull($model->getModifiedDate()),
        ];
    }

    /**
     * @param array<string, mixed> $array
     * @return Customer
     */
    public function toModel(array $array): DataModel
    {
        return new Customer(
            (int) (Arr::get($array, 'id') ?? 0),
            self::idOrNull(Arr::get($array, 'mergedIntoId')),
            $this->dateFormatter->getDateTimeOrNull(Arr::get($array, 'lastSeenAt')),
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
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }
}
