<?php

namespace Siren\Reporting\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Reporting\Core\Models\CollaboratorBalance;

/**
 * Adapter for converting between CollaboratorBalance models and array representations.
 *
 * @see CollaboratorBalance
 */
class CollaboratorBalanceAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    /**
     * Convert a CollaboratorBalance model to an array.
     *
     * @param CollaboratorBalance $model
     * @return array
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'collaboratorId' => $model->getCollaboratorId(),
            'currency' => $model->getCurrency(),
            'status' => $model->getStatus(),
            'totalValue' => $model->getTotalValue(),
            'dateModified' => $this->dateFormatterService->getDateStringOrNull($model->getModifiedDate()),
        ];
    }

    /**
     * Convert an array to a CollaboratorBalance model.
     *
     * @param array $array
     * @return CollaboratorBalance
     */
    public function toModel(array $array): DataModel
    {
        return new CollaboratorBalance(
            Arr::get($array, 'id'),
            Arr::get($array, 'collaboratorId'),
            Arr::get($array, 'currency'),
            Arr::get($array, 'status'),
            Arr::get($array, 'totalValue'),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateModified'))
        );
    }
}
