<?php

namespace Siren\Configs\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Configs\Core\Models\Config;

class ConfigAdapter implements ModelAdapter
{
    /**
     * Converts a Config model instance to its array representation for storage or serialization.
     *
     * @param Config $model The Config model to convert.
     * @return array Associative array with keys: type, subtype, configKey, value.
     */
    public function toArray(DataModel $model): array
    {
        return [
            'type' => $model->getType(),
            'subtype' => $model->getSubtype(),
            'configKey' => $model->getKey(),
            'value' => $model->getValue()
        ];
    }

    /**
     * Converts an array representation to a Config model instance.
     *
     * @param array $array Associative array with keys: type, subtype, configKey, value.
     * @return Config The created Config model instance.
     */
    public function toModel(array $array): DataModel
    {
        return new Config(
            Arr::get($array, 'type'),
            Arr::get($array, 'subtype'),
            Arr::get($array, 'configKey'),
            Arr::get($array, 'value'),
        );
    }
}