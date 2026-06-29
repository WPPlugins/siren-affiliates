<?php

namespace Siren\Collaborators\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Models\Alias;

class AliasAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    /**
     * @param Alias $model
     * @return array
     */
    public function toArray(DataModel $model): array
    {
        return [
            'code' => $model->getCode(),
            'type' => $model->getType(),
            'collaboratorId' => $model->getCollaboratorId(),
            'dateIssued' => $this->dateFormatterService->getDateStringOrNull($model->getIssuedDate()),
        ];
    }

    public function toModel(array $array): DataModel
    {
        return new Alias(
            Arr::get($array, 'code', ''),
            Arr::get($array, 'type', ''),
            Arr::get($array, 'collaboratorId', 0),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateIssued')),
        );
    }
}