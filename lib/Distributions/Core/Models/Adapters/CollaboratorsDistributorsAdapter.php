<?php

namespace Siren\Distributions\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Distributions\Core\Models\CollaboratorsDistributors;

class CollaboratorsDistributorsAdapter implements ModelAdapter
{
    /**
     * @param CollaboratorsDistributors $model
     * @return array
     */
    public function toArray(DataModel $model): array
    {
        return [
            'collaboratorId' => $model->getCollaboratorId(),
            'distributorId' => $model->getDistributorId()
        ];
    }

    /**
     * @param array{collaboratorId:int, distributorId:int} $array
     * @return DataModel
     */
    public function toModel(array $array): DataModel
    {
        return new CollaboratorsDistributors(
            Arr::get($array, 'collaboratorId'),
            Arr::get($array, 'distributorId')
        );
    }
}
