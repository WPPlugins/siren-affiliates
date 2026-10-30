<?php

namespace Siren\Conversions\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Conversions\Core\Models\Conversion;

class ConversionAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    /**
     * @inheritDoc
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'engagementId' => $model->getEngagementId(),
            'transactionId' => $model->getTransactionId(),
            'obligationId' => $model->getObligationId(),
            'status' => $model->getStatus(),
            'type' => $model->getType(),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
            'dateModified' => $this->dateFormatterService->getDateStringOrNull($model->getModifiedDate()),
            'wonZeroReward' => $model instanceof Conversion && $model->wonZeroReward() ? 1 : 0,
        ];
    }

    /**
     * @inheritDoc
     */
    public function toModel(array $array): DataModel
    {
        return new Conversion(
            Arr::get($array, 'id'),
            Arr::get($array, 'engagementId'),
            Arr::get($array, 'transactionId'),
            Arr::get($array, 'obligationId'),
            Arr::get($array, 'type'),
            Arr::get($array, 'status'),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateCreated')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateModified')),
            // A record read from somewhere that does not carry the column,
            // such as a connected site's copy, reads as no win of nothing.
            (bool) (int) (Arr::get($array, 'wonZeroReward') ?? 0),
        );
    }
}