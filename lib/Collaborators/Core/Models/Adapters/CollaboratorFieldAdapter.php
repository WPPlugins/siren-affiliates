<?php

namespace Siren\Collaborators\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Models\CollaboratorField;

/**
 * Converts collaborator custom fields to and from their table rows.
 *
 * Typed for any model, as the migration channel that copies these rows
 * takes it. It reads and builds only {@see CollaboratorField}.
 *
 * @implements ModelAdapter<DataModel>
 */
class CollaboratorFieldAdapter implements ModelAdapter
{
    public function __construct(protected DateFormatterService $dateFormatterService)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        if (!$model instanceof CollaboratorField) {
            throw new \InvalidArgumentException(\esc_html('Expected a collaborator custom field, got ' . get_class($model) . '.'));
        }

        return [
            'id' => $model->getId(),
            'collaboratorId' => $model->getCollaboratorId(),
            'fieldKey' => $model->getKey(),
            'fieldValue' => $model->getValue(),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
            'dateModified' => $this->dateFormatterService->getDateStringOrNull($model->getModifiedDate()),
        ];
    }

    /**
     * @param array<mixed> $array
     */
    public function toModel(array $array): DataModel
    {
        return new CollaboratorField(
            (int) Arr::get($array, 'id'),
            (int) Arr::get($array, 'collaboratorId'),
            (string) (Arr::get($array, 'fieldKey') ?? ''),
            (string) (Arr::get($array, 'fieldValue') ?? ''),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateCreated')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateModified'))
        );
    }
}
