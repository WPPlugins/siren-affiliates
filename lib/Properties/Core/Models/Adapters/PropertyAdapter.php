<?php

namespace Siren\Properties\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Interfaces\CanConvertDatabaseStringToDateTime;
use Siren\Vendor\PHPNomad\Database\Interfaces\CanConvertToDatabaseDateString;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Properties\Core\Enums\PropertyKind;
use Siren\Properties\Core\Models\Property;

/**
 * @implements ModelAdapter<Property>
 */
class PropertyAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatter;

    public function __construct(
        CanConvertToDatabaseDateString $toDb,
        CanConvertDatabaseStringToDateTime $fromDb
    ) {
        $this->dateFormatter = new DateFormatterService($toDb, $fromDb);
    }

    /**
     * @param Property $model
     * @return array<string, mixed>
     */
    public function toArray($model): array
    {
        return [
            'id' => $model->getId(),
            'orgId' => $model->getOrgId(),
            'name' => $model->getName(),
            'siteUrl' => $model->getSiteUrl(),
            'platform' => $model->getPlatform(),
            'activationId' => $model->getActivationId(),
            'status' => $model->getStatus(),
            'kind' => $model->getKind(),
            'dateCreated' => $this->dateFormatter->getDateStringOrNull($model->getCreatedDate()),
            'dateModified' => $this->dateFormatter->getDateStringOrNull($model->getModifiedDate()),
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function toModel(array $data): Property
    {
        $activationId = $data['activationId'] ?? null;
        if ($activationId === '') {
            $activationId = null;
        }

        return new Property(
            (int)($data['id'] ?? 0),
            (int)($data['orgId'] ?? 0),
            $data['name'] ?? '',
            $data['siteUrl'] ?? '',
            $data['platform'] ?? 'wordpress',
            $activationId !== null ? (string)$activationId : null,
            $data['status'] ?? 'active',
            $this->dateFormatter->getDateTimeOrNull($data['dateCreated'] ?? null),
            $this->dateFormatter->getDateTimeOrNull($data['dateModified'] ?? null),
            PropertyKind::fromStored($data['kind'] ?? null)
        );
    }
}
