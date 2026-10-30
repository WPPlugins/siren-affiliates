<?php

namespace Siren\Inbound\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Inbound\Core\Models\InboundHeldOrder;

/**
 * Converts held orders to and from their table rows.
 *
 * @implements ModelAdapter<InboundHeldOrder>
 */
class InboundHeldOrderAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    /**
     * @param InboundHeldOrder $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'sourceSlug' => $model->getSourceSlug(),
            'externalId' => $model->getExternalId(),
            'amount' => $model->getAmount(),
            'currency' => $model->getCurrency(),
            'claimAmount' => $model->getClaimAmount(),
            'claimCurrency' => $model->getClaimCurrency(),
            'customerId' => $model->getCustomerId(),
            'orderLines' => $model->getOrderLines() === null ? null : json_encode($model->getOrderLines()),
            'couponCodes' => $model->getCouponCodes() === [] ? null : json_encode($model->getCouponCodes()),
            'propertyId' => $model->getPropertyId(),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
        ];
    }

    /**
     * @param array<mixed> $array
     */
    public function toModel(array $array): DataModel
    {
        return new InboundHeldOrder(
            (int) Arr::get($array, 'id'),
            (string) (Arr::get($array, 'sourceSlug') ?? ''),
            (string) (Arr::get($array, 'externalId') ?? ''),
            (int) (Arr::get($array, 'amount') ?? 0),
            self::nullableString(Arr::get($array, 'currency')),
            self::nullableInt(Arr::get($array, 'claimAmount')),
            self::nullableString(Arr::get($array, 'claimCurrency')),
            self::nullableString(Arr::get($array, 'customerId')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateCreated')),
            self::lines(Arr::get($array, 'orderLines')),
            self::codes(Arr::get($array, 'couponCodes')),
            self::nullableInt(Arr::get($array, 'propertyId'))
        );
    }

    /**
     * @param mixed $value
     */
    protected static function nullableString($value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }

    /**
     * Decodes the stored lines. A row held before lines were kept has none.
     *
     * @param mixed $value
     * @return array<int, array<string, mixed>>|null
     */
    protected static function lines($value): ?array
    {
        if (is_array($value)) {
            return $value;
        }

        if (!is_string($value) || $value === '') {
            return null;
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) && $decoded !== [] ? $decoded : null;
    }

    /**
     * Decodes the stored coupon codes. A row held before codes were kept has none.
     *
     * @param mixed $value
     * @return string[]
     */
    protected static function codes($value): array
    {
        if (is_string($value) && $value !== '') {
            $value = json_decode($value, true);
        }

        if (!is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, fn($code): bool => is_string($code) && $code !== ''));
    }

    /**
     * @param mixed $value
     */
    protected static function nullableInt($value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }
}
