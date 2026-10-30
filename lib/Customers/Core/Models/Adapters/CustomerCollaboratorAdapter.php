<?php

namespace Siren\Customers\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Customers\Core\Models\CustomerCollaborator;

/**
 * @implements ModelAdapter<CustomerCollaborator>
 */
class CustomerCollaboratorAdapter implements ModelAdapter
{
    public function __construct(
        protected DateFormatterService $dateFormatter
    ) {
    }

    /**
     * @param CustomerCollaborator $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'customerId' => $model->getCustomerId(),
            'collaboratorId' => $model->getCollaboratorId(),
            'dateCreated' => $this->dateFormatter->getDateStringOrNull($model->getCreatedDate()),
        ];
    }

    /**
     * @param array<string, mixed> $array
     * @return CustomerCollaborator
     */
    public function toModel(array $array): DataModel
    {
        return new CustomerCollaborator(
            (int) (Arr::get($array, 'id') ?? 0),
            (int) (Arr::get($array, 'customerId') ?? 0),
            (int) (Arr::get($array, 'collaboratorId') ?? 0),
            $this->dateFormatter->getDateTimeOrNull(Arr::get($array, 'dateCreated'))
        );
    }
}
