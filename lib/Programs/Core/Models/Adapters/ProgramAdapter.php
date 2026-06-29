<?php

namespace Siren\Programs\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Programs\Core\Models\Program;

class ProgramAdapter implements ModelAdapter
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
            'name' => $model->getName(),
            'incentiveType' => $model->getIncentiveType(),
            'incentiveResolverType' => $model->getIncentiveResolverType(),
            'status' => $model->getStatus(),
            'description' => $model->getDescription(),
            'units' => $model->getUnits(),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
            'dateModified' => $this->dateFormatterService->getDateStringOrNull($model->getModifiedDate()),
        ];
    }

    /**
     * @inheritDoc
     */
    public function toModel(array $array): DataModel
    {
        return new Program(
            Arr::get($array, 'id'),
            Arr::get($array, 'name'),
            Arr::get($array, 'description'),
            Arr::get($array, 'incentiveType'),
            Arr::get($array, 'incentiveResolverType'),
            Arr::get($array, 'status'),
            Arr::get($array, 'units'),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateCreated')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateModified'))
        );
    }
}