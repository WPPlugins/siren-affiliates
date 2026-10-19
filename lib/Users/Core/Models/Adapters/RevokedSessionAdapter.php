<?php

namespace Siren\Users\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Users\Core\Models\RevokedSession;

class RevokedSessionAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    /**
     * @param RevokedSession $model
     * @return array
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'jti' => $model->getJti(),
            'expiresAt' => $model->getExpiresAt(),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
        ];
    }

    /**
     * @param array $array
     * @return RevokedSession
     */
    public function toModel(array $array): DataModel
    {
        return new RevokedSession(
            (int) Arr::get($array, 'id'),
            (string) Arr::get($array, 'jti'),
            (int) Arr::get($array, 'expiresAt'),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateCreated'))
        );
    }
}
