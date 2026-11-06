<?php

namespace Siren\FeatureFlagDefaults\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\FeatureFlagDefaults\Core\Models\FeatureFlagDefault;

/**
 * @implements ModelAdapter<FeatureFlagDefault>
 */
class FeatureFlagDefaultAdapter implements ModelAdapter
{
    /**
     * @param FeatureFlagDefault $model
     * @return array{id: int, flag: string}
     */
    public function toArray(DataModel $model): array
    {
        return ['id' => $model->getId(), 'flag' => $model->getFlag()];
    }

    /**
     * @param array<string, mixed> $array
     * @return FeatureFlagDefault
     */
    public function toModel(array $array): DataModel
    {
        return new FeatureFlagDefault((int) Arr::get($array, 'id'), (string) Arr::get($array, 'flag'));
    }
}
