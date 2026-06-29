<?php

namespace Siren\Distributions\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Distributions\Core\Models\DistributionTransactionCompiler;

class DistributionTransactionCompilerAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    /**
     * @param DistributionTransactionCompiler $model
     * @return array
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'distributionId' => $model->getDistributionId(),
            'transactionCompiler' => $model->getTransactionCompiler()
        ];
    }

    /**
     * @param array $array
     * @return DistributionTransactionCompiler
     */
    public function toModel(array $array): DataModel
    {
        return new DistributionTransactionCompiler(
            Arr::get($array, 'id'),
            Arr::get($array, 'distributionId'),
            Arr::get($array, 'transactionCompiler')
        );
    }
}