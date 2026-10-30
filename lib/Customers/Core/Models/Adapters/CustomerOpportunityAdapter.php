<?php

namespace Siren\Customers\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Customers\Core\Models\CustomerOpportunity;

/**
 * @implements ModelAdapter<CustomerOpportunity>
 */
class CustomerOpportunityAdapter implements ModelAdapter
{
    public function __construct(
        protected DateFormatterService $dateFormatter
    ) {
    }

    /**
     * @param CustomerOpportunity $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'customerId' => $model->getCustomerId(),
            'opportunityId' => $model->getOpportunityId(),
            'customerIdentityId' => $model->getCustomerIdentityId(),
            'dateCreated' => $this->dateFormatter->getDateStringOrNull($model->getCreatedDate()),
        ];
    }

    /**
     * @param array<string, mixed> $array
     * @return CustomerOpportunity
     */
    public function toModel(array $array): DataModel
    {
        return new CustomerOpportunity(
            (int) (Arr::get($array, 'id') ?? 0),
            (int) (Arr::get($array, 'customerId') ?? 0),
            (int) (Arr::get($array, 'opportunityId') ?? 0),
            self::idOrNull(Arr::get($array, 'customerIdentityId')),
            $this->dateFormatter->getDateTimeOrNull(Arr::get($array, 'dateCreated'))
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
