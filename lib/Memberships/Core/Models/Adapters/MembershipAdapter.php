<?php

namespace Siren\Memberships\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Memberships\Core\Enums\Roles;
use Siren\Memberships\Core\Models\Membership;

class MembershipAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    /**
     * Converts a Membership model to an array.
     *
     * @param Membership $model
     * @return array
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'userId' => $model->getUserId(),
            'orgId' => $model->getOrgId(),
            'role' => $model->getRole(),
            'status' => $model->getStatus(),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
            'dateModified' => $this->dateFormatterService->getDateStringOrNull($model->getModifiedDate()),
        ];
    }

    /**
     * Converts an array to a Membership model.
     *
     * @param array $array
     * @return Membership
     */
    public function toModel(array $array): DataModel
    {
        return new Membership(
            (int)Arr::get($array, 'id'),
            (int)Arr::get($array, 'userId'),
            (int)Arr::get($array, 'orgId'),
            // Rows written before the rename hold the old platform manager value.
            Roles::normalize((string) Arr::get($array, 'role', Roles::Admin)),
            Arr::get($array, 'status', 'active'),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateCreated')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateModified'))
        );
    }
}
