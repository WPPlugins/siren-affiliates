<?php

namespace Siren\Utilities\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Utilities\Core\Models\Lock;

class LockAdapter implements ModelAdapter
{
    public function __construct(
        protected DateFormatterService $dateFormatter
    ) {
    }

    /**
     * @param Lock $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'lockKey' => $model->getLockKey(),
            'ownerToken' => $model->getOwnerToken(),
            'acquiredAt' => $this->dateFormatter->getDateStringOrNull($model->getAcquiredAt()),
            'expiresAt' => $this->dateFormatter->getDateStringOrNull($model->getExpiresAt()),
            'createdDate' => $this->dateFormatter->getDateStringOrNull($model->getCreatedDate()),
        ];
    }

    /**
     * @param array<string, mixed> $array
     * @return Lock
     */
    public function toModel(array $array): DataModel
    {
        return new Lock(
            (int) (Arr::get($array, 'id') ?? 0),
            (string) (Arr::get($array, 'lockKey') ?? ''),
            (string) (Arr::get($array, 'ownerToken') ?? ''),
            $this->dateFormatter->getDateTimeOrNull(Arr::get($array, 'acquiredAt')),
            $this->dateFormatter->getDateTimeOrNull(Arr::get($array, 'expiresAt')),
            $this->dateFormatter->getDateTimeOrNull(Arr::get($array, 'createdDate'))
        );
    }
}
