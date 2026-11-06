<?php

namespace Siren\Inbound\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Inbound\Core\Models\InboundDeliveryReceipt;

/**
 * Converts delivery receipts to and from their table rows.
 *
 * @implements ModelAdapter<InboundDeliveryReceipt>
 */
class InboundDeliveryReceiptAdapter implements ModelAdapter
{
    /**
     * @param InboundDeliveryReceipt $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'connectionId' => $model->getConnectionId(),
            'topic' => $model->getTopic(),
            'firstVerifiedAt' => $model->getFirstVerifiedAt(),
            'lastVerifiedAt' => $model->getLastVerifiedAt(),
            'sender' => $model->getSender(),
            'lastRefusedAt' => $model->getLastRefusedAt(),
            'refusedReason' => $model->getRefusedReason(),
            'refusedSender' => $model->getRefusedSender(),
        ];
    }

    /**
     * @param array<mixed> $array
     */
    public function toModel(array $array): DataModel
    {
        return new InboundDeliveryReceipt(
            (int) Arr::get($array, 'id'),
            (int) Arr::get($array, 'connectionId'),
            (string) (Arr::get($array, 'topic') ?? ''),
            self::intOrNull(Arr::get($array, 'firstVerifiedAt')),
            self::intOrNull(Arr::get($array, 'lastVerifiedAt')),
            self::stringOrNull(Arr::get($array, 'sender')),
            self::intOrNull(Arr::get($array, 'lastRefusedAt')),
            self::stringOrNull(Arr::get($array, 'refusedReason')),
            self::stringOrNull(Arr::get($array, 'refusedSender'))
        );
    }

    private static function intOrNull(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }

    private static function stringOrNull(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }
}
