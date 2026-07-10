<?php

namespace Siren\Distributions\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Distributions\Core\Models\DistributorPostAllocationAction;

class DistributorPostAllocationActionAdapter implements ModelAdapter
{
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'distributorId' => $model->getDistributorId(),
            'actionType' => $model->getActionType(),
        ];
    }

    public function toModel(array $array): DataModel
    {
        return new DistributorPostAllocationAction(
            Arr::get($array, 'id'),
            Arr::get($array, 'distributorId'),
            Arr::get($array, 'actionType'),
        );
    }
}
