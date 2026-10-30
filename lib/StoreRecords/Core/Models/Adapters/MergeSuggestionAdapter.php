<?php

namespace Siren\StoreRecords\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\StoreRecords\Core\Models\MergeSuggestion;

/**
 * @implements ModelAdapter<MergeSuggestion>
 */
class MergeSuggestionAdapter implements ModelAdapter
{
    public function __construct(
        protected DateFormatterService $dateFormatter
    ) {
    }

    /**
     * @param MergeSuggestion $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'recordId' => $model->getRecordId(),
            'otherRecordId' => $model->getOtherRecordId(),
            'matchSignal' => $model->getSignal(),
            'strength' => $model->getStrength(),
            'state' => $model->getState(),
            'dateCreated' => $this->dateFormatter->getDateStringOrNull($model->getCreatedDate()),
            'dateModified' => $this->dateFormatter->getDateStringOrNull($model->getModifiedDate()),
        ];
    }

    /**
     * @param array<string, mixed> $array
     * @return MergeSuggestion
     */
    public function toModel(array $array): DataModel
    {
        return new MergeSuggestion(
            (int) (Arr::get($array, 'id') ?? 0),
            (int) (Arr::get($array, 'recordId') ?? 0),
            (int) (Arr::get($array, 'otherRecordId') ?? 0),
            (string) (Arr::get($array, 'matchSignal') ?? ''),
            (int) (Arr::get($array, 'strength') ?? 0),
            (string) (Arr::get($array, 'state') ?? MergeSuggestion::STATE_OPEN),
            $this->dateFormatter->getDateTimeOrNull(Arr::get($array, 'dateCreated')),
            $this->dateFormatter->getDateTimeOrNull(Arr::get($array, 'dateModified'))
        );
    }
}
