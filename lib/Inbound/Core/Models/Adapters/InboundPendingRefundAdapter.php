<?php

namespace Siren\Inbound\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Inbound\Core\Models\InboundPendingRefund;

/**
 * Converts pending refunds to and from their table rows.
 *
 * @implements ModelAdapter<InboundPendingRefund>
 */
class InboundPendingRefundAdapter implements ModelAdapter
{
    public function __construct(protected DateFormatterService $dateFormatterService)
    {
    }

    /**
     * @param InboundPendingRefund $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'sourceSlug' => $model->getSourceSlug(),
            'eventType' => $model->getEventType(),
            'orderType' => $model->getOrderType(),
            'orderId' => $model->getOrderId(),
            'refundKey' => $model->getRefundKey(),
            'payload' => json_encode($model->getPayload()),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
        ];
    }

    /**
     * @param array<mixed> $array
     */
    public function toModel(array $array): DataModel
    {
        return new InboundPendingRefund(
            (int) Arr::get($array, 'id'),
            (string) (Arr::get($array, 'sourceSlug') ?? ''),
            (string) (Arr::get($array, 'eventType') ?? ''),
            (string) (Arr::get($array, 'orderType') ?? ''),
            (string) (Arr::get($array, 'orderId') ?? ''),
            (string) (Arr::get($array, 'refundKey') ?? ''),
            self::payload(Arr::get($array, 'payload')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateCreated'))
        );
    }

    /**
     * @return array<mixed>
     */
    private static function payload(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }

        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($decoded) ? $decoded : [];
    }
}
