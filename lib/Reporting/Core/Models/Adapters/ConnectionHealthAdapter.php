<?php

namespace Siren\Reporting\Core\Models\Adapters;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Reporting\Core\Models\ConnectionHealth;

/**
 * Converts connection health records to and from their stored rows.
 *
 * @see ConnectionHealth
 * @implements ModelAdapter<ConnectionHealth>
 */
class ConnectionHealthAdapter implements ModelAdapter
{
    public function __construct(protected DateFormatterService $dates)
    {
    }

    /**
     * @param ConnectionHealth $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'kind' => $model->getKind(),
            'connectionKey' => $model->getConnectionKey(),
            'propertyId' => $model->getPropertyId(),
            'propertyName' => $model->getPropertyName(),
            'source' => $model->getSource(),
            'name' => $model->getName(),
            'status' => $model->getStatus(),
            'reason' => $model->getReason(),
            'lastActivityAt' => $this->dates->getDateStringOrNull($model->getLastActivityAt()),
            'checkedAt' => $this->dates->getDateStringOrNull($model->getCheckedAt()),
        ];
    }

    /**
     * @param array<string, mixed> $array
     */
    public function toModel(array $array): DataModel
    {
        $propertyId = $array['propertyId'] ?? null;
        $reason = $array['reason'] ?? null;
        $lastActivity = $array['lastActivityAt'] ?? null;

        return new ConnectionHealth(
            (int) $array['id'],
            (string) $array['kind'],
            (string) $array['connectionKey'],
            $propertyId === null ? null : (int) $propertyId,
            (string) ($array['propertyName'] ?? ''),
            (string) $array['source'],
            (string) $array['name'],
            (string) $array['status'],
            $reason === null ? null : (string) $reason,
            $lastActivity === null ? null : $this->dates->getDateTimeOrNull((string) $lastActivity),
            $this->dates->getDateTimeOrNull(isset($array['checkedAt']) ? (string) $array['checkedAt'] : null) ?? new DateTime()
        );
    }
}
