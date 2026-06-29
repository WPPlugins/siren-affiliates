<?php

namespace Siren\Commerce\Adapters;

use InvalidArgumentException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Commerce\Models\Currency;

class CurrencyAdapter implements ModelAdapter
{
    /**
     * Converts a Currency object to an array.
     *
     * @param Currency $model The DataModel object to convert.
     * @return array The converted array representation of the DataModel object.
     */
    public function toArray(DataModel $model): array
    {
        if (!$model instanceof Currency) {
            throw new InvalidArgumentException('The provided model is not a currency.');
        }

        return [
            'id' => $model->getId(),
            'symbol' => $model->getSymbol(),
            'position' => $model->getPosition()
        ];
    }

    /**
     * Converts an array to a Currency object.
     *
     * @param array $array The array data to convert.
     * @return Currency The converted DataModel object.
     */
    public function toModel(array $array): Currency
    {
        return new Currency(
            Arr::get($array, 'id'),
            Arr::get($array, 'symbol'),
            Arr::get($array, 'position')
        );
    }
}