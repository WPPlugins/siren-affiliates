<?php

namespace Siren\Coupons\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Coupons\Core\Models\Coupon;

/**
 * @implements ModelAdapter<Coupon>
 */
class CouponAdapter implements ModelAdapter
{
    public function __construct(
        protected DateFormatterService $dateFormatter
    ) {
    }

    /**
     * @param Coupon $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'code' => $model->getCode(),
            'holderId' => $model->getHolderId(),
            'mergedIntoId' => $model->getMergedIntoId(),
            'currency' => $model->getCurrency(),
            'dateCreated' => $this->dateFormatter->getDateStringOrNull($model->getCreatedDate()),
            'dateModified' => $this->dateFormatter->getDateStringOrNull($model->getModifiedDate()),
        ];
    }

    /**
     * @param array<string, mixed> $array
     * @return Coupon
     */
    public function toModel(array $array): DataModel
    {
        return new Coupon(
            (int) (Arr::get($array, 'id') ?? 0),
            (string) (Arr::get($array, 'code') ?? ''),
            self::idOrNull(Arr::get($array, 'holderId')),
            self::idOrNull(Arr::get($array, 'mergedIntoId')),
            self::textOrNull(Arr::get($array, 'currency')),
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

    /**
     * @param mixed $value
     */
    protected static function textOrNull($value): ?string
    {
        return $value === null || (string) $value === '' ? null : (string) $value;
    }
}
