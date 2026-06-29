<?php

namespace Siren\Programs\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Programs\Core\Models\ProgramTransactionCompiler;

class ProgramTransactionCompilerAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    /**
     * @inheritDoc
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'programId' => $model->getProgramId(),
            'transactionCompiler' => $model->getTransactionCompiler()
        ];
    }

    /**
     * @inheritDoc
     */
    public function toModel(array $array): DataModel
    {
        return new ProgramTransactionCompiler(
            Arr::get($array, 'id'),
            Arr::get($array, 'programId'),
            Arr::get($array, 'transactionCompiler')
        );
    }
}