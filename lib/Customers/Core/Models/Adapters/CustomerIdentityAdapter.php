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
     * The two account facts are left out: only
     * {@see \Siren\Customers\Service\Services\CustomerRecorder::recordSale()}
     * writes them, so a WordPress install, whose table may lack the
     * columns, never sends them.
     *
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
     * An account fact as stored: 1, 0 or null. A table from before the
     * columns has no such key, which reads as null.
     */
    private static function answerOf(mixed $value): ?bool
    {
        return $value === null || $value === '' ? null : (bool) (int) $value;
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
            $shared['modifiedDate'],
            self::answerOf(Arr::get($array, CustomerIdentity::HOLDS_ACCOUNT_COLUMN)),
            self::answerOf(Arr::get($array, CustomerIdentity::STAFF_COLUMN))
        );
    }
}
