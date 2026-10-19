<?php

namespace Siren\Obligations\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Obligations\Core\Models\Obligation;

class ObligationAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    /**
     * @param Obligation $model
     * @return array
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'collaboratorId' => $model->getCollaboratorId(),
            'status' => $model->getStatus(),
            'awardType' => $model->getAwardType(),
            'value' => $model->getValue(),
            'payoutId' => $model->getPayoutId(),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
            'dateModified' => $this->dateFormatterService->getDateStringOrNull($model->getModifiedDate()),
            // Set while a store's migration brought it in store credit and an
            // org admin has not approved the store's imported store credit.
            // It can't be paid out.
            'heldForProperty' => $model->getHeldForProperty(),
        ];
    }

    /**
     * @param $array array
     * @return Obligation
     */
    public function toModel(array $array): DataModel
    {
        return new Obligation(
            Arr::get($array, 'id'),
            Arr::get($array, 'collaboratorId'),
            Arr::get($array, 'status'),
            Arr::get($array, 'awardType'),
            Arr::get($array, 'value'),
            Arr::get($array, 'payoutId'),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateCreated')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateModified')),
            Arr::get($array, 'heldForProperty') !== null ? (int) Arr::get($array, 'heldForProperty') : null
        );
    }
}