<?php

namespace Siren\ProgramGroups\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\ProgramGroups\Core\Models\ProgramGroup;

class ProgramGroupAdapter implements ModelAdapter
{
    /**
     * @param ProgramGroup $model
     * @return array
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'name' => $model->getName(),
            'description' => $model->getDescription(),
            'sorter' => $model->getSorter()
        ];
    }

    /**
     * @param array $array
     * @return ProgramGroup
     */
    public function toModel(array $array): DataModel
    {
        return new ProgramGroup(
            Arr::get($array, 'id'),
            Arr::get($array, 'name', ''),
            Arr::get($array, 'description', ''),
            Arr::get($array, 'sorter'),
        );
    }
}
