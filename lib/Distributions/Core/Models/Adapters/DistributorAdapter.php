<?php

namespace Siren\Distributions\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Distributions\Core\Models\Distributor;

class DistributorAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    /**
     * @param Distributor $model
     * @return array
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'name' => $model->getName(),
            'description' => $model->getDescription(),
            'distributionResolver' => $model->getDistributionResolver(),
            'distributionPoolResolver' => $model->getDistributionPoolResolver(),
            'status' => $model->getStatus(),
            'units' => $model->getUnits(),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
            'dateModified' => $this->dateFormatterService->getDateStringOrNull($model->getModifiedDate()),
        ];
    }

    /**
     * @param array $array
     * @return Distributor
     */
    public function toModel(array $array): DataModel
    {
        return new Distributor(
            Arr::get($array, 'id'),
            Arr::get($array, 'name'),
            Arr::get($array, 'description'),
            Arr::get($array, 'distributionResolver'),
            Arr::get($array, 'distributionPoolResolver'),
            Arr::get($array, 'status'),
            Arr::get($array, 'units'),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateCreated')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateModified'))
        );
    }
}
