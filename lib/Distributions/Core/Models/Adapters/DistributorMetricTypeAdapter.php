<?php

namespace Siren\Distributions\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Distributions\Core\Models\DistributorMetricType;

/**
 * Adapter for the distributor × metric type row. Only handles the row
 * itself — calculation args live in `wp_siren_configs` and are surfaced
 * by the `metricTypes` Distributor field resolver (if/when added), not
 * by this adapter.
 */
class DistributorMetricTypeAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'distributorId' => $model->getDistributorId(),
            'metricType' => $model->getMetricType(),
            'calculationType' => $model->getCalculationType(),
        ];
    }

    public function toModel(array $array): DataModel
    {
        return new DistributorMetricType(
            Arr::get($array, 'id'),
            Arr::get($array, 'distributorId'),
            Arr::get($array, 'metricType'),
            (string) Arr::get($array, 'calculationType', 'fixed'),
        );
    }
}
