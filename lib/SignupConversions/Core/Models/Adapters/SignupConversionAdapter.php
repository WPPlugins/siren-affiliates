<?php

namespace Siren\SignupConversions\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\SignupConversions\Core\Models\SignupConversion;

/**
 * @implements ModelAdapter<SignupConversion>
 */
class SignupConversionAdapter implements ModelAdapter
{
    /**
     * @param SignupConversion $model
     * @return array{id: int, orgId: int, userId: int, attribution: string, createdAt: int, claimedAt: int|null, outcome: string|null}
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'orgId' => $model->getOrgId(),
            'userId' => $model->getUserId(),
            'attribution' => $model->getAttribution(),
            'createdAt' => $model->getCreatedAt(),
            'claimedAt' => $model->getClaimedAt(),
            'outcome' => $model->getOutcome(),
        ];
    }

    /**
     * @param array<string, mixed> $array
     * @return SignupConversion
     */
    public function toModel(array $array): DataModel
    {
        $claimedAt = Arr::get($array, 'claimedAt');
        $outcome = Arr::get($array, 'outcome');

        return new SignupConversion(
            (int) Arr::get($array, 'id'),
            (int) Arr::get($array, 'orgId'),
            (int) Arr::get($array, 'userId'),
            (string) (Arr::get($array, 'attribution') ?? '{}'),
            (int) Arr::get($array, 'createdAt'),
            $claimedAt !== null && $claimedAt !== '' ? (int) $claimedAt : null,
            $outcome !== null && $outcome !== '' ? (string) $outcome : null
        );
    }
}
