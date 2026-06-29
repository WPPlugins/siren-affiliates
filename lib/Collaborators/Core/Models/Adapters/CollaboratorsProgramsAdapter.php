<?php

namespace Siren\Collaborators\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Models\CollaboratorsPrograms;

class CollaboratorsProgramsAdapter implements ModelAdapter
{
    /**
     * @param CollaboratorsPrograms $model
     * @return array
     */
    public function toArray(DataModel $model): array
    {
        return [
            'collaboratorId' => $model->getCollaboratorId(),
            'programId' => $model->getProgramId()
        ];
    }

    /**
     * @param array{collaboratorId:int, programId:int} $array
     * @return DataModel
     */
    public function toModel(array $array): DataModel
    {
        return new CollaboratorsPrograms(
            Arr::get($array, 'collaboratorId'),
            Arr::get($array, 'programId')
        );
    }
}