<?php

namespace Siren\EmailConfirmations\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\EmailConfirmations\Core\Models\ConfirmationWindow;

/**
 * @implements ModelAdapter<ConfirmationWindow>
 */
class ConfirmationWindowAdapter implements ModelAdapter
{
    /**
     * @param ConfirmationWindow $model
     * @return array{id: int, userId: int, orgId: int, openedAt: int, warnedAt: int|null}
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'userId' => $model->getUserId(),
            'orgId' => $model->getOrgId(),
            'openedAt' => $model->getOpenedAt(),
            'warnedAt' => $model->getWarnedAt(),
            'createdLoginId' => $model->getCreatedLoginId(),
        ];
    }

    /**
     * @param array<string, mixed> $array
     * @return ConfirmationWindow
     */
    public function toModel(array $array): DataModel
    {
        $warnedAt = Arr::get($array, 'warnedAt');
        $createdLoginId = Arr::get($array, 'createdLoginId');

        return new ConfirmationWindow(
            (int) Arr::get($array, 'id'),
            (int) Arr::get($array, 'userId'),
            (int) Arr::get($array, 'orgId'),
            (int) Arr::get($array, 'openedAt'),
            $warnedAt !== null && $warnedAt !== '' ? (int) $warnedAt : null,
            is_string($createdLoginId) && $createdLoginId !== '' ? $createdLoginId : null
        );
    }
}
