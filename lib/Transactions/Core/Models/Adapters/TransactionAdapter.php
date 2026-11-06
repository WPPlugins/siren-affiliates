<?php

namespace Siren\Transactions\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Transactions\Core\Models\Transaction;

class TransactionAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    /**
     * @param Transaction $model
     * @return array
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'status' => $model->getStatus(),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
            // Stored as the column holds it, as ConversionAdapter writes wonZeroReward.
            'isTest' => $model->isTest() ? 1 : 0,
            'opportunityId' => $model->getOpportunityId(),
        ];
    }

    /**
     * @param $array array
     * @return Transaction
     */
    public function toModel(array $array): DataModel
    {
        return new Transaction(
            Arr::get($array, 'id'),
            Arr::get($array, 'status'),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateCreated')),
            (bool) (int) (Arr::get($array, 'isTest') ?? 0),
            self::idOrNull(Arr::get($array, 'opportunityId'))
        );
    }

    /**
     * A stored id as a number, or null when the column holds none.
     */
    protected static function idOrNull(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }
}