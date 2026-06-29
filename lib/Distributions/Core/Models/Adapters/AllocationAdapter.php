<?php

namespace Siren\Distributions\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Distributions\Core\Models\Allocation;

class AllocationAdapter implements ModelAdapter
{
    public function toArray(DataModel $model): array
    {
        return [
            'distributionId' => $model->getDistributionId(),
            'obligationId' => $model->getObligationId(),
            'status' => $model->getStatus(),
        ];
    }

    public function toModel(array $array): DataModel
    {
        return new Allocation(
            Arr::get($array, 'distributionId'),
            Arr::get($array, 'obligationId'),
            Arr::get($array, 'status')
        );
    }
}