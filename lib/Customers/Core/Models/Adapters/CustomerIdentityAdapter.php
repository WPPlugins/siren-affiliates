<?php

namespace Siren\Customers\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Customers\Core\Models\CustomerIdentity;
use Siren\StoreRecords\Core\Traits\MapsStoreIdentityFields;

/**
 * @implements ModelAdapter<CustomerIdentity>
 */
class CustomerIdentityAdapter implements ModelAdapter
{
    use MapsStoreIdentityFields;

    public function __construct(DateFormatterService $dateFormatter)
    {
        $this->dateFormatter = $dateFormatter;
    }

    /**
     * @param CustomerIdentity $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            ...$this->storeIdentityToArray($model),
            'customerId' => $model->getCustomerId(),
            'emailHash' => $model->getEmailHash(),
            'emailKeyId' => $model->getEmailKeyId(),
            'name' => $model->getName(),
            'lastSeenAt' => $this->dateFormatter->getDateStringOrNull($model->getLastSeenAt()),
        ];
    }

    /**
     * @param array<string, mixed> $array
     * @return CustomerIdentity
     */
    public function toModel(array $array): DataModel
    {
        $shared = $this->storeIdentityFromArray($array);

        return new CustomerIdentity(
            $shared['id'],
            (int) (Arr::get($array, 'customerId') ?? 0),
            (string) (Arr::get($array, 'emailHash') ?? ''),
            (string) (Arr::get($array, 'emailKeyId') ?? ''),
            (string) (Arr::get($array, 'name') ?? ''),
            $this->dateFormatter->getDateTimeOrNull(Arr::get($array, 'lastSeenAt')),
            $shared['propertyId'],
            $shared['integration'],
            $shared['platformId'],
            $shared['deleted'],
            $shared['createdDate'],
            $shared['modifiedDate']
        );
    }
}
