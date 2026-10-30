<?php

namespace Siren\StoreRecords\Core\Traits;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\StoreRecords\Core\Interfaces\StoreIdentity;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * Reads and writes the fields every identity shares, for an identity
 * model's adapter. The adapter adds its own record id and match columns.
 */
trait MapsStoreIdentityFields
{
    protected DateFormatterService $dateFormatter;

    /**
     * @return array<string, mixed>
     */
    protected function storeIdentityToArray(StoreIdentity $identity): array
    {
        return [
            Fields::ID => $identity->getId(),
            Fields::PROPERTY_ID => $identity->getPropertyId(),
            Fields::INTEGRATION => $identity->getIntegration(),
            Fields::PLATFORM_ID => $identity->getPlatformId(),
            Fields::DELETED => $identity->isDeleted() ? 1 : 0,
            Fields::DATE_CREATED => $this->dateFormatter->getDateStringOrNull($identity->getCreatedDate()),
            Fields::DATE_MODIFIED => $this->dateFormatter->getDateStringOrNull($identity->getModifiedDate()),
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array{id: int, propertyId: int, integration: string, platformId: string|null, deleted: bool, createdDate: DateTime|null, modifiedDate: DateTime|null}
     */
    protected function storeIdentityFromArray(array $row): array
    {
        return [
            'id' => (int) (Arr::get($row, Fields::ID) ?? 0),
            'propertyId' => (int) (Arr::get($row, Fields::PROPERTY_ID) ?? Fields::EVERY_PROPERTY),
            'integration' => (string) (Arr::get($row, Fields::INTEGRATION) ?? Fields::EVERY_INTEGRATION),
            'platformId' => Fields::platformIdOrNull(Arr::get($row, Fields::PLATFORM_ID)),
            'deleted' => (bool) (int) (Arr::get($row, Fields::DELETED) ?? 0),
            'createdDate' => $this->dateFormatter->getDateTimeOrNull(Arr::get($row, Fields::DATE_CREATED)),
            'modifiedDate' => $this->dateFormatter->getDateTimeOrNull(Arr::get($row, Fields::DATE_MODIFIED)),
        ];
    }
}
