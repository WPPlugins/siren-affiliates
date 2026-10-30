<?php

namespace Siren\Coupons\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Coupons\Core\Models\CouponIdentity;
use Siren\StoreRecords\Core\Traits\MapsStoreIdentityFields;

/**
 * @implements ModelAdapter<CouponIdentity>
 */
class CouponIdentityAdapter implements ModelAdapter
{
    use MapsStoreIdentityFields;

    public function __construct(DateFormatterService $dateFormatter)
    {
        $this->dateFormatter = $dateFormatter;
    }

    /**
     * @param CouponIdentity $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            ...$this->storeIdentityToArray($model),
            'couponId' => $model->getCouponId(),
            'code' => $model->getCode(),
            'bindingCode' => $model->getBindingCode(),
        ];
    }

    /**
     * @param array<string, mixed> $array
     * @return CouponIdentity
     */
    public function toModel(array $array): DataModel
    {
        $shared = $this->storeIdentityFromArray($array);

        return new CouponIdentity(
            $shared['id'],
            (int) (Arr::get($array, 'couponId') ?? 0),
            (string) (Arr::get($array, 'code') ?? ''),
            (string) (Arr::get($array, 'bindingCode') ?? ''),
            $shared['propertyId'],
            $shared['integration'],
            $shared['platformId'],
            $shared['deleted'],
            $shared['createdDate'],
            $shared['modifiedDate']
        );
    }
}
