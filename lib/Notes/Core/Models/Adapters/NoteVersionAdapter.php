<?php

namespace Siren\Notes\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Notes\Core\Models\NoteVersion;

/**
 * Converts kept note versions to and from their table rows.
 *
 * Typed for any model, as the migration channel that copies these rows
 * takes it. It reads and builds only {@see NoteVersion}.
 *
 * @implements ModelAdapter<DataModel>
 */
class NoteVersionAdapter implements ModelAdapter
{
    public function __construct(protected DateFormatterService $dates)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        if (!$model instanceof NoteVersion) {
            throw new \InvalidArgumentException(\esc_html('Expected a kept note version, got ' . get_class($model) . '.'));
        }

        return [
            'id' => $model->getId(),
            'noteId' => $model->getNoteId(),
            'body' => $model->getBody(),
            'memberId' => $model->getMemberId(),
            'writtenDate' => $this->dates->getDateStringOrNull($model->getWrittenDate()),
        ];
    }

    /**
     * @param array<string, mixed> $array
     */
    public function toModel(array $array): DataModel
    {
        $memberId = Arr::get($array, 'memberId');

        return new NoteVersion(
            (int) Arr::get($array, 'id'),
            (int) Arr::get($array, 'noteId'),
            (string) Arr::get($array, 'body'),
            $memberId === null ? null : (int) $memberId,
            $this->dates->getDateTimeOrNull(Arr::get($array, 'writtenDate')),
        );
    }
}
