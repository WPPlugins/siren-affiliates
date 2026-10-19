<?php

namespace Siren\Memberships\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Memberships\Core\Models\MembershipProperty;

/**
 * @implements ModelAdapter<MembershipProperty>
 */
class MembershipPropertyAdapter implements ModelAdapter
{
    public function __construct(protected DateFormatterService $dateFormatterService)
    {
    }

    /**
     * @param MembershipProperty $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'membershipId' => $model->getMembershipId(),
            'propertyId' => $model->getPropertyId(),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
        ];
    }

    /**
     * @param array<string, mixed> $array
     */
    public function toModel(array $array): DataModel
    {
        return new MembershipProperty(
            (int) Arr::get($array, 'id'),
            (int) Arr::get($array, 'membershipId'),
            (int) Arr::get($array, 'propertyId'),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateCreated'))
        );
    }
}
