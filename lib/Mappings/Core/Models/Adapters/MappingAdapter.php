<?php

namespace Siren\Mappings\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Mappings\Core\Models\Mapping;

class MappingAdapter implements ModelAdapter
{
    /**
     * Converts a Mapping model to its array representation for storage or transmission.
     *
     * @param Mapping $model The mapping model to convert.
     * @return array<string, int|string> Array containing mapping data with keys: localId, externalId, localType, externalType. The externalId is converted to an integer if numeric.
     *
     * @see toModel()
     * @see convertToIntegerIfNumber()
     */
    public function toArray(DataModel $model): array
    {
        return [
            'localId'      => $model->getLocalId(),
            'externalId'   => $this->convertToIntegerIfNumber($model->getExternalId()),
            'localType'    => $model->getLocalType(),
            'externalType' => $model->getExternalType(),
        ];
    }

    /**
     * Converts an array of mapping data into a Mapping model instance.
     *
     * @param array<string, int|string> $array Array containing mapping data with keys: localId, externalId, localType, externalType.
     * @return Mapping The constructed mapping model.
     *
     * @see toArray()
     */
    public function toModel(array $array): DataModel
    {
        return new Mapping(
            Arr::get($array, 'localId'),
            Arr::get($array, 'externalId'),
            Arr::get($array, 'localType'),
            Arr::get($array, 'externalType'),
        );
    }

    /**
     * Convert externalId to integer if it's numeric.
     *
     * @param string|int $externalId
     *
     * @return string|int
     */
    public function convertToIntegerIfNumber($externalId)
    {
        if (is_numeric($externalId)) {
            return (int) $externalId;
        } else {
            return (string) $externalId;
        }
    }
}