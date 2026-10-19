<?php

namespace Siren\EngineActivity\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\EngineActivity\Core\Models\EngineActivityPeriod;

/**
 * Adapter for converting between EngineActivityPeriod models and array representations.
 *
 * @see EngineActivityPeriod
 *
 * @implements ModelAdapter<EngineActivityPeriod>
 */
class EngineActivityPeriodAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    /**
     * Converts an EngineActivityPeriod model to an array.
     *
     * @param EngineActivityPeriod $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'activityType' => $model->getActivityType(),
            'periodValue' => $model->getPeriodValue(),
            'count' => $model->getCount(),
            'dateModified' => $this->dateFormatterService->getDateStringOrNull($model->getModifiedDate()),
        ];
    }

    /**
     * Converts an array to an EngineActivityPeriod model.
     *
     * @param array<string, mixed> $array
     * @return EngineActivityPeriod
     */
    public function toModel(array $array): DataModel
    {
        return new EngineActivityPeriod(
            Arr::get($array, 'id'),
            Arr::get($array, 'activityType'),
            Arr::get($array, 'periodValue'),
            Arr::get($array, 'count'),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateModified'))
        );
    }
}
