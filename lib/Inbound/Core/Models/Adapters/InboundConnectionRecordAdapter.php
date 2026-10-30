<?php

namespace Siren\Inbound\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Inbound\Core\Models\InboundConnectionRecord;

/**
 * @implements ModelAdapter<InboundConnectionRecord>
 */
class InboundConnectionRecordAdapter implements ModelAdapter
{
    public function __construct(protected DateFormatterService $dateFormatterService)
    {
    }

    /**
     * @param InboundConnectionRecord $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'orgId' => $model->getOrgId(),
            'propertyId' => $model->getPropertyId(),
            'sourceSlug' => $model->getSourceSlug(),
            'mode' => $model->getMode(),
            'token' => $model->getToken(),
            'signingSecret' => $model->getSealedSigningSecret(),
            'storefrontKey' => $model->getStorefrontKey(),
            'storefrontSecret' => $model->getSealedStorefrontSecret(),
            'storefrontIssuedAt' => $model->getStorefrontIssuedAt(),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
            'dateModified' => $this->dateFormatterService->getDateStringOrNull($model->getModifiedDate()),
        ];
    }

    /**
     * @param array<string, mixed> $array
     */
    public function toModel(array $array): DataModel
    {
        return new InboundConnectionRecord(
            (int) Arr::get($array, 'id'),
            (int) (Arr::get($array, 'orgId') ?? 0),
            (int) Arr::get($array, 'propertyId'),
            (string) Arr::get($array, 'sourceSlug'),
            (string) (Arr::get($array, 'mode') ?? 'live'),
            (string) Arr::get($array, 'token'),
            self::nullableString(Arr::get($array, 'signingSecret')),
            self::nullableString(Arr::get($array, 'storefrontKey')),
            self::nullableString(Arr::get($array, 'storefrontSecret')),
            self::nullableInt(Arr::get($array, 'storefrontIssuedAt')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateCreated')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateModified'))
        );
    }

    protected static function nullableString(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }

    protected static function nullableInt(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }
}
