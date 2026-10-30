<?php

namespace Siren\Properties\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Properties\Core\Models\CustomCurrencyProperty;

/**
 * @implements ModelAdapter<CustomCurrencyProperty>
 */
class CustomCurrencyPropertyAdapter implements ModelAdapter
{
    public function __construct(protected DateFormatterService $dateFormatterService)
    {
    }

    /**
     * @param CustomCurrencyProperty $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'currencyCode' => $model->getCurrencyCode(),
            'propertyId' => $model->getPropertyId(),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
        ];
    }

    /**
     * @param array<string, mixed> $array
     */
    public function toModel(array $array): DataModel
    {
        return new CustomCurrencyProperty(
            (int) Arr::get($array, 'id'),
            (string) Arr::get($array, 'currencyCode'),
            (int) Arr::get($array, 'propertyId'),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateCreated'))
        );
    }
}
