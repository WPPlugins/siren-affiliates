<?php

namespace Siren\Distributions\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Distributions\Core\Models\Distribution;

class DistributionAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    /**
     * @param Distribution $model
     * @return array
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'distributorId' => $model->getDistributorId(),
            'status' => $model->getStatus(),
            'value' => $model->getValue(),
            'triggerDate' => $this->dateFormatterService->getDateStringOrNull($model->getTriggerDate()),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
            'dateModified' => $this->dateFormatterService->getDateStringOrNull($model->getModifiedDate()),
        ];
    }

    /**
     * @param $array array {id: int, trackingId: string, status: string, fullName: string, nickname: string, email: string}
     * @return Distribution
     */
    public function toModel(array $array): DataModel
    {
        return new Distribution(
            Arr::get($array, 'id'),
            Arr::get($array, 'distributorId'),
            Arr::get($array, 'value'),
            Arr::get($array, 'status'),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'triggerDate')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateCreated')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateModified'))
        );
    }
}