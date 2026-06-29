<?php

namespace Siren\Fulfillments\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Fulfillments\Core\Models\Fulfillment;

class FulfillmentAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    /**
     * @param Fulfillment $model
     * @return array
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'status' => $model->getStatus(),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
            'dateModified' => $this->dateFormatterService->getDateStringOrNull($model->getModifiedDate()),
        ];
    }

    /**
     * @param $array array
     * @return Fulfillment
     */
    public function toModel(array $array): DataModel
    {
        return new Fulfillment(
            Arr::get($array, 'id'),
            Arr::get($array, 'status', 'pending'),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateCreated')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateModified'))
        );
    }
}