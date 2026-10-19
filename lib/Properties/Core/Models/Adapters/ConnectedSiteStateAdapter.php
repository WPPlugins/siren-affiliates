<?php

namespace Siren\Properties\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Interfaces\CanConvertDatabaseStringToDateTime;
use Siren\Vendor\PHPNomad\Database\Interfaces\CanConvertToDatabaseDateString;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Properties\Core\Models\ConnectedSiteState;

/**
 * @implements ModelAdapter<ConnectedSiteState>
 */
class ConnectedSiteStateAdapter implements ModelAdapter
{
    protected DateFormatterService $dates;

    public function __construct(CanConvertToDatabaseDateString $toDb, CanConvertDatabaseStringToDateTime $fromDb)
    {
        $this->dates = new DateFormatterService($toDb, $fromDb);
    }

    /**
     * @param ConnectedSiteState $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        $forwarding = $model->isForwarding();

        return [
            'id' => $model->getId(),
            'orgId' => $model->getOrgId(),
            'propertyId' => $model->getPropertyId(),
            'forwarding' => $forwarding === null ? null : (int) $forwarding,
            'localDataDeletedAt' => $this->dates->getDateStringOrNull($model->getLocalDataDeletedAt()),
            'cutOverAt' => $this->dates->getDateStringOrNull($model->getCutOverAt()),
            'reportedAt' => $this->dates->getDateStringOrNull($model->getReportedAt()),
            'lastEventAt' => $this->dates->getDateStringOrNull($model->getLastEventAt()),
            'dateCreated' => $this->dates->getDateStringOrNull($model->getCreatedDate()),
        ];
    }

    /**
     * @param array<string, mixed> $array
     */
    public function toModel(array $array): DataModel
    {
        $forwarding = $array['forwarding'] ?? null;

        return new ConnectedSiteState(
            (int) ($array['id'] ?? 0),
            (int) ($array['orgId'] ?? 0),
            (int) ($array['propertyId'] ?? 0),
            $forwarding === null ? null : (bool) $forwarding,
            $this->dates->getDateTimeOrNull($array['localDataDeletedAt'] ?? null),
            $this->dates->getDateTimeOrNull($array['reportedAt'] ?? null),
            $this->dates->getDateTimeOrNull($array['lastEventAt'] ?? null),
            $this->dates->getDateTimeOrNull($array['dateCreated'] ?? null),
            $this->dates->getDateTimeOrNull($array['cutOverAt'] ?? null),
        );
    }
}
