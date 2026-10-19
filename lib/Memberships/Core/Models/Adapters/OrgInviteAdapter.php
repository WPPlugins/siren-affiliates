<?php

namespace Siren\Memberships\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Memberships\Core\Enums\Roles;
use Siren\Memberships\Core\Models\OrgInvite;

/**
 * @implements ModelAdapter<OrgInvite>
 */
class OrgInviteAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    /**
     * @param OrgInvite $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'orgId' => $model->getOrgId(),
            'email' => $model->getEmail(),
            'role' => $model->getRole(),
            'tokenHash' => $model->getTokenHash(),
            'expiresAt' => $model->getExpiresAt(),
            'usedAt' => $model->getUsedAt(),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
        ];
    }

    /**
     * @param array<string, mixed> $array
     * @return OrgInvite
     */
    public function toModel(array $array): DataModel
    {
        $usedAt = Arr::get($array, 'usedAt');

        return new OrgInvite(
            (int) Arr::get($array, 'id'),
            (int) Arr::get($array, 'orgId'),
            (string) Arr::get($array, 'email'),
            // An invite sent before the rename holds the old platform manager value.
            Roles::normalize((string) Arr::get($array, 'role')),
            (string) Arr::get($array, 'tokenHash'),
            (int) Arr::get($array, 'expiresAt'),
            $usedAt === null ? null : (int) $usedAt,
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateCreated'))
        );
    }
}
