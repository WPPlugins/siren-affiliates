<?php

namespace Siren\Programs\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Programs\Core\Models\ProgramPostConversionAction;

class ProgramPostConversionActionAdapter implements ModelAdapter
{
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'programId' => $model->getProgramId(),
            'actionType' => $model->getActionType(),
        ];
    }

    public function toModel(array $array): DataModel
    {
        return new ProgramPostConversionAction(
            Arr::get($array, 'id'),
            Arr::get($array, 'programId'),
            Arr::get($array, 'actionType'),
        );
    }
}
