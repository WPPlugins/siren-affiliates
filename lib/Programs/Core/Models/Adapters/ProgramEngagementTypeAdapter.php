<?php

namespace Siren\Programs\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Programs\Core\Models\ProgramEngagementType;

/**
 * Adapter for the program × engagement type row. Only handles the row
 * itself — calculation args live in `wp_siren_configs` and are surfaced
 * by the `engagementTypes` Program field resolver, not by this adapter.
 */
class ProgramEngagementTypeAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'programId' => $model->getProgramId(),
            'engagementType' => $model->getEngagementType(),
            'calculationType' => $model->getCalculationType(),
        ];
    }

    public function toModel(array $array): DataModel
    {
        return new ProgramEngagementType(
            Arr::get($array, 'id'),
            Arr::get($array, 'programId'),
            Arr::get($array, 'engagementType'),
            (string) Arr::get($array, 'calculationType', 'fixed'),
        );
    }
}
