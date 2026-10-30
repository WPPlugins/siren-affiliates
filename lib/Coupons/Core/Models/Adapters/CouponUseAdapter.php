<?php

namespace Siren\Coupons\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Coupons\Core\Models\CouponUse;

/**
 * @implements ModelAdapter<CouponUse>
 */
class CouponUseAdapter implements ModelAdapter
{
    public function __construct(
        protected DateFormatterService $dateFormatter
    ) {
    }

    /**
     * @param CouponUse $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'couponId' => $model->getCouponId(),
            'couponIdentityId' => $model->getCouponIdentityId(),
            'opportunityId' => $model->getOpportunityId(),
            'transactionId' => $model->getTransactionId(),
            'dateCreated' => $this->dateFormatter->getDateStringOrNull($model->getCreatedDate()),
        ];
    }

    /**
     * @param array<string, mixed> $array
     * @return CouponUse
     */
    public function toModel(array $array): DataModel
    {
        return new CouponUse(
            (int) (Arr::get($array, 'id') ?? 0),
            (int) (Arr::get($array, 'couponId') ?? 0),
            (int) (Arr::get($array, 'couponIdentityId') ?? 0),
            CouponAdapter::idOrNull(Arr::get($array, 'opportunityId')),
            CouponAdapter::idOrNull(Arr::get($array, 'transactionId')),
            $this->dateFormatter->getDateTimeOrNull(Arr::get($array, 'dateCreated'))
        );
    }
}
