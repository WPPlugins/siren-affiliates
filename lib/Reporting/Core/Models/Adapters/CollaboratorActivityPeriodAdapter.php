<?php

namespace Siren\Reporting\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Reporting\Core\Models\CollaboratorActivityPeriod;

/**
 * Adapter for converting between CollaboratorActivityPeriod models and array representations.
 *
 * @see CollaboratorActivityPeriod
 */
class CollaboratorActivityPeriodAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    /**
     * Convert a CollaboratorActivityPeriod model to an array.
     *
     * @param CollaboratorActivityPeriod $model
     * @return array
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'collaboratorId' => $model->getCollaboratorId(),
            'activityType' => $model->getActivityType(),
            'periodType' => $model->getPeriodType(),
            'periodValue' => $model->getPeriodValue(),
            'count' => $model->getCount(),
            'dateModified' => $this->dateFormatterService->getDateStringOrNull($model->getModifiedDate()),
        ];
    }

    /**
     * Convert an array to a CollaboratorActivityPeriod model.
     *
     * @param array $array
     * @return CollaboratorActivityPeriod
     */
    public function toModel(array $array): DataModel
    {
        return new CollaboratorActivityPeriod(
            Arr::get($array, 'id'),
            Arr::get($array, 'collaboratorId'),
            Arr::get($array, 'activityType'),
            Arr::get($array, 'periodType'),
            Arr::get($array, 'periodValue'),
            Arr::get($array, 'count'),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateModified')),
            // Only Siren Cloud's rows carry a store.
            (int) ($array['propertyId'] ?? 0)
        );
    }
}
