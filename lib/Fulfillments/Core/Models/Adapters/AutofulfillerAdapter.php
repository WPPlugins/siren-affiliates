<?php

namespace Siren\Fulfillments\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Fulfillments\Core\Models\Autofulfiller;

class AutofulfillerAdapter implements ModelAdapter
{
    /**
     * @param Autofulfiller $model
     * @return array
     */
    public function toArray(DataModel $model): array
    {
        return [
            'currency' => $model->getCurrency(),
            'method' => $model->getMethod()
        ];
    }

    /**
     * @param $array array
     * @return Autofulfiller
     */
    public function toModel(array $array): DataModel
    {
        return new Autofulfiller(
            Arr::get($array, 'currency', ''),
            Arr::get($array, 'method', '')
        );
    }
}