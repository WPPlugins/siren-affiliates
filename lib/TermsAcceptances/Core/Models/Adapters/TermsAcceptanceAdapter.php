<?php

namespace Siren\TermsAcceptances\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\TermsAcceptances\Core\Models\TermsAcceptance;

/**
 * @implements ModelAdapter<TermsAcceptance>
 */
class TermsAcceptanceAdapter implements ModelAdapter
{
    /**
     * @param TermsAcceptance $model
     * @return array{id: int, orgId: int, userId: int, context: string, termsVersion: string|null, privacyVersion: string, acceptedAt: int}
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'orgId' => $model->getOrgId(),
            'userId' => $model->getUserId(),
            'context' => $model->getContext(),
            'termsVersion' => $model->getTermsVersion(),
            'privacyVersion' => $model->getPrivacyVersion(),
            'acceptedAt' => $model->getAcceptedAt(),
        ];
    }

    /**
     * @param array<string, mixed> $array
     * @return TermsAcceptance
     */
    public function toModel(array $array): DataModel
    {
        $termsVersion = Arr::get($array, 'termsVersion');

        return new TermsAcceptance(
            (int) Arr::get($array, 'id'),
            (int) Arr::get($array, 'orgId'),
            (int) Arr::get($array, 'userId'),
            (string) Arr::get($array, 'context'),
            $termsVersion !== null && $termsVersion !== '' ? (string) $termsVersion : null,
            (string) Arr::get($array, 'privacyVersion'),
            (int) Arr::get($array, 'acceptedAt')
        );
    }
}
