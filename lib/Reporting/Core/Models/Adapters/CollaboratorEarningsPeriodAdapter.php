<?php

namespace Siren\Reporting\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Reporting\Core\Models\CollaboratorEarningsPeriod;

/**
 * Adapter for converting between CollaboratorEarningsPeriod models and array representations.
 *
 * @see CollaboratorEarningsPeriod
 */
class CollaboratorEarningsPeriodAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    /**
     * Convert a CollaboratorEarningsPeriod model to an array.
     *
     * @param CollaboratorEarningsPeriod $model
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
            'totalValue' => $model->getTotalValue(),
            'dateModified' => $this->dateFormatterService->getDateStringOrNull($model->getModifiedDate()),
        ];
    }

    /**
     * Convert an array to a CollaboratorEarningsPeriod model.
     *
     * @param array $array
     * @return CollaboratorEarningsPeriod
     */
    public function toModel(array $array): DataModel
    {
        return new CollaboratorEarningsPeriod(
            Arr::get($array, 'id'),
            Arr::get($array, 'collaboratorId'),
            Arr::get($array, 'currency'),
            Arr::get($array, 'periodType'),
            Arr::get($array, 'periodValue'),
            Arr::get($array, 'totalValue'),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateModified'))
        );
    }
}
