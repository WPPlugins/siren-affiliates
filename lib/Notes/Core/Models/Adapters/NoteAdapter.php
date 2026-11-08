<?php

namespace Siren\Notes\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Notes\Core\Models\Note;

class NoteAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    /**
     * Convert a model to an array.
     *
     * @param Note $model
     * @return array
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'content' => $model->getContent(),
            'creationSource' => $model->getCreationSource(),
            'creationSourceId' => $model->getCreationSourceId(),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
            'body' => $model->getBody(),
            'editedDate' => $this->dateFormatterService->getDateStringOrNull($model->getEditedDate()),
        ];
    }

    /**
     * Convert an array to a model.
     *
     * @param array $array
     * @return DataModel
     */
    public function toModel(array $array): DataModel
    {
        return new Note(
            Arr::get($array, 'id'),
            Arr::get($array, 'content'),
            Arr::get($array, 'creationSource'),
            Arr::get($array, 'creationSourceId'),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateCreated')),
            Arr::get($array, 'body'),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'editedDate')),
        );
    }
}