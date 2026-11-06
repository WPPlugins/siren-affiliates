<?php

namespace Siren\Inbound\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Inbound\Core\Models\SiteCheck;

/**
 * Converts site checks to and from their table rows.
 *
 * @implements ModelAdapter<SiteCheck>
 */
class SiteCheckAdapter implements ModelAdapter
{
    /**
     * @param SiteCheck $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'code' => $model->getCode(),
            'propertyId' => $model->getPropertyId(),
            'integration' => $model->getIntegration(),
            'createdAt' => $model->getCreatedAt(),
            'expiresAt' => $model->getExpiresAt(),
            'uses' => $model->getUses(),
            'seenAt' => $model->getSeenAt(),
            'seenVia' => $model->getSeenVia(),
            'seenSource' => $model->getSeenSource(),
            'seenOrigin' => $model->getSeenOrigin(),
            'opportunityId' => $model->getOpportunityId(),
            'seenPropertyId' => $model->getSeenPropertyId(),
        ];
    }

    /**
     * @param array<mixed> $array
     */
    public function toModel(array $array): DataModel
    {
        return new SiteCheck(
            (int) Arr::get($array, 'id'),
            (string) (Arr::get($array, 'code') ?? ''),
            self::intOrNull(Arr::get($array, 'propertyId')),
            self::stringOrNull(Arr::get($array, 'integration')),
            (int) Arr::get($array, 'createdAt'),
            (int) Arr::get($array, 'expiresAt'),
            (int) (Arr::get($array, 'uses') ?? 0),
            self::intOrNull(Arr::get($array, 'seenAt')),
            self::stringOrNull(Arr::get($array, 'seenVia')),
            self::stringOrNull(Arr::get($array, 'seenSource')),
            self::stringOrNull(Arr::get($array, 'seenOrigin')),
            self::intOrNull(Arr::get($array, 'opportunityId')),
            self::intOrNull(Arr::get($array, 'seenPropertyId'))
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
