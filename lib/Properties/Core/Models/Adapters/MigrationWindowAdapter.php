<?php

namespace Siren\Properties\Core\Models\Adapters;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Interfaces\CanConvertDatabaseStringToDateTime;
use Siren\Vendor\PHPNomad\Database\Interfaces\CanConvertToDatabaseDateString;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Properties\Core\Models\MigrationWindow;

/**
 * @implements ModelAdapter<MigrationWindow>
 */
class MigrationWindowAdapter implements ModelAdapter
{
    protected DateFormatterService $dates;

    public function __construct(CanConvertToDatabaseDateString $toDb, CanConvertDatabaseStringToDateTime $fromDb)
    {
        $this->dates = new DateFormatterService($toDb, $fromDb);
    }

    /**
     * @param MigrationWindow $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'orgId' => $model->getOrgId(),
            'propertyId' => $model->getPropertyId(),
            'openedAt' => $this->dates->getDateStringOrNull($model->getOpenedAt()),
            'closesAt' => $this->dates->getDateStringOrNull($model->getClosesAt()),
            'closedAt' => $this->dates->getDateStringOrNull($model->getClosedAt()),
            'currencyResolutions' => $model->getCurrencyResolutions() === [] ? null : json_encode($model->getCurrencyResolutions()),
            'importedAt' => $this->dates->getDateStringOrNull($model->getImportedAt()),
        ];
    }

    /**
     * @return array<string, array{action: string, code?: string}>
     */
    protected static function decodeResolutions(mixed $stored): array
    {
        $decoded = is_string($stored) && $stored !== '' ? json_decode($stored, true) : $stored;

        if (!is_array($decoded)) {
            return [];
        }

        $resolutions = [];

        foreach ($decoded as $code => $choice) {
            if (is_array($choice) && is_string($choice['action'] ?? null)) {
                $resolutions[(string) $code] = isset($choice['code']) && is_string($choice['code'])
                    ? ['action' => $choice['action'], 'code' => $choice['code']]
                    : ['action' => $choice['action']];
            }
        }

        return $resolutions;
    }

    /**
     * @param array<string, mixed> $array
     */
    public function toModel(array $array): DataModel
    {
        return new MigrationWindow(
            (int) ($array['id'] ?? 0),
            (int) ($array['orgId'] ?? 0),
            (int) ($array['propertyId'] ?? 0),
            $this->dates->getDateTimeOrNull($array['openedAt'] ?? null) ?? new DateTime('@0'),
            $this->dates->getDateTimeOrNull($array['closesAt'] ?? null) ?? new DateTime('@0'),
            $this->dates->getDateTimeOrNull($array['closedAt'] ?? null),
            self::decodeResolutions($array['currencyResolutions'] ?? null),
            $this->dates->getDateTimeOrNull($array['importedAt'] ?? null),
        );
    }
}
