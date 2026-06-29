<?php

namespace Siren\Notes\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Notes\Core\Models\NoteSource;

class NoteSourceAdapter implements ModelAdapter
{
    public function __construct()
    {
    }

    /**
     * Convert a model to an array.
     *
     * @param NoteSource $model
     * @return array
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'noteId' => $model->getNoteId(),
            'sourceId' => $model->getSourceId(),
            'sourceType' => $model->getSourceType(),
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
        return new NoteSource(
            (int) Arr::get($array, 'id'),
            (int) Arr::get($array, 'noteId'),
            (int) Arr::get($array, 'sourceId'),
            (string) Arr::get($array, 'sourceType'),
        );
    }
}
