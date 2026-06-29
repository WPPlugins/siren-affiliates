<?php

namespace Siren\Metrics\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Metrics\Core\Models\Metric;

class MetricAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    /**
     * @param Metric $model
     * @return array
     */
    public function toArray(DataModel $model): array
    {
        return [
          'id' => $model->getId(),
          'collaboratorId' => $model->getCollaboratorId(),
          'distributionId' => $model->getDistributionId(),
          'score' => $model->getScore(),
          'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
          'dateModified' => $this->dateFormatterService->getDateStringOrNull($model->getModifiedDate()),
        ];
    }

    /**
     * @return Metric
     */
    public function toModel(array $array): DataModel
    {
        return new Metric(
            Arr::get($array, 'id'),
            Arr::get($array, 'collaboratorId'),
            Arr::get($array, 'distributionId'),
            Arr::get($array, 'score'),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateCreated')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateModified'))
        );
    }
}