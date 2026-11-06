<?php

namespace Siren\Properties\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Properties\Core\Models\StoreCollaborator;

/**
 * @implements ModelAdapter<StoreCollaborator>
 */
class StoreCollaboratorAdapter implements ModelAdapter
{
    public function __construct(protected DateFormatterService $dateFormatterService)
    {
    }

    /**
     * @param StoreCollaborator $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'collaboratorId' => $model->getCollaboratorId(),
            'propertyId' => $model->getPropertyId(),
            'source' => $model->getSource(),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
            'mergeInto' => $model->getMergeInto(),
            'email' => $model->getEmail(),
            'confirmationSentAt' => $this->dateFormatterService->getDateStringOrNull($model->getConfirmationSentAt()),
            'moveEmailSentAt' => $this->dateFormatterService->getDateStringOrNull($model->getMoveEmailSentAt()),
            'moveEmailDueAt' => $this->dateFormatterService->getDateStringOrNull($model->getMoveEmailDueAt()),
        ];
    }

    /**
     * @param array<string, mixed> $array
     */
    public function toModel(array $array): DataModel
    {
        return new StoreCollaborator(
            (int) Arr::get($array, 'id'),
            (int) Arr::get($array, 'collaboratorId'),
            (int) Arr::get($array, 'propertyId'),
            (string) Arr::get($array, 'source'),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateCreated')),
            Arr::get($array, 'mergeInto') === null ? null : (int) Arr::get($array, 'mergeInto'),
            Arr::get($array, 'email') === null ? null : (string) Arr::get($array, 'email'),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'confirmationSentAt')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'moveEmailSentAt')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'moveEmailDueAt')),
        );
    }
}
