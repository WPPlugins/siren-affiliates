<?php

namespace Siren\Reporting\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Reporting\Core\Models\CollaboratorStanding;

/**
 * Adapter for converting between CollaboratorStanding models and array representations.
 *
 * @see CollaboratorStanding
 */
class CollaboratorStandingAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    /**
     * Convert a CollaboratorStanding model to an array.
     *
     * @param CollaboratorStanding $model
     * @return array
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'collaboratorId' => $model->getCollaboratorId(),
            'currency' => $model->getCurrency(),
            'periodType' => $model->getPeriodType(),
            'periodValue' => $model->getPeriodValue(),
            'percentile' => $model->getPercentile(),
            'totalEarnings' => $model->getTotalEarnings(),
            'computedAt' => $this->dateFormatterService->getDateStringOrNull($model->getComputedAt()),
        ];
    }

    /**
     * Convert an array to a CollaboratorStanding model.
     *
     * @param array $array
     * @return CollaboratorStanding
     */
    public function toModel(array $array): DataModel
    {
        return new CollaboratorStanding(
            Arr::get($array, 'id'),
            Arr::get($array, 'collaboratorId'),
            Arr::get($array, 'currency'),
            Arr::get($array, 'periodType'),
            Arr::get($array, 'periodValue'),
            Arr::get($array, 'percentile'),
            Arr::get($array, 'totalEarnings'),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'computedAt'))
        );
    }
}
