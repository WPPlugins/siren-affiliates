<?php

namespace Siren\Fulfillments\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Fulfillments\Core\Models\Payout;

class PayoutAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    /**
     * @param Payout $model
     * @return array
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
            'dateModified' => $this->dateFormatterService->getDateStringOrNull($model->getModifiedDate()),
            'value' => $model->getValue(),
            'status' => $model->getStatus(),
            'currency' => $model->getCurrency(),
            'collaboratorId' => $model->getCollaboratorId(),
            'fulfillmentId' => $model->getFulfillmentId(),
            'datePaid' => $this->dateFormatterService->getDateStringOrNull($model->getPaidDate()),
            'failureReason' => $model->getFailureReason(),
            'dateFailed' => $this->dateFormatterService->getDateStringOrNull($model->getFailedDate()),
            // Set while a store's migration brought it in store credit and an
            // org admin has not approved the store's imported store credit.
            // It is never sent, exported for payment or marked paid until
            // then.
            'heldForProperty' => $model->getHeldForProperty(),
        ];
    }

    /**
     * @param $array array {id: int, status: string, fullName: string, nickname: string, email: string}
     * @return Payout
     */
    public function toModel(array $array): DataModel
    {
        return new Payout(
            Arr::get($array, 'id'),
            Arr::get($array, 'value'),
            Arr::get($array, 'currency'),
            Arr::get($array, 'status'),
            Arr::get($array, 'collaboratorId'),
            Arr::get($array, 'fulfillmentId'),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'datePaid')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateCreated')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateModified')),
            Arr::get($array, 'failureReason'),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateFailed')),
            Arr::get($array, 'heldForProperty') !== null ? (int) Arr::get($array, 'heldForProperty') : null
        );
    }
}