<?php

namespace Siren\OAuth\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\OAuth\Core\Models\OAuthRefreshToken;

/**
 * @implements ModelAdapter<OAuthRefreshToken>
 */
class OAuthRefreshTokenAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    /**
     * @param OAuthRefreshToken $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'tokenHash' => $model->getTokenHash(),
            'clientId' => $model->getClientId(),
            'scopes' => $model->getScopes(),
            'resourceUri' => $model->getResourceUri(),
            'expiresAt' => $this->dateFormatterService->getDateStringOrNull($model->getExpiresAt()),
            'revoked' => $model->getRevoked(),
            'orgId' => $model->getOrgId(),
            'familyId' => $model->getFamilyId(),
            'rotatedAt' => $this->dateFormatterService->getDateStringOrNull($model->getRotatedAt()),
            'parentId' => $model->getParentId(),
            'reissuedAt' => $this->dateFormatterService->getDateStringOrNull($model->getReissuedAt()),
            'attemptHash' => $model->getAttemptHash(),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
        ];
    }

    /**
     * @param array<string, mixed> $array
     */
    public function toModel(array $array): DataModel
    {
        return new OAuthRefreshToken(
            (int) ($array['id'] ?? 0),
            (string) ($array['tokenHash'] ?? ''),
            (string) ($array['clientId'] ?? ''),
            (string) ($array['scopes'] ?? '[]'),
            isset($array['resourceUri']) ? (string) $array['resourceUri'] : null,
            $this->dateFormatterService->getDateTimeOrNull($array['expiresAt'] ?? null),
            (int) ($array['revoked'] ?? 0),
            $this->dateFormatterService->getDateTimeOrNull($array['dateCreated'] ?? null),
            isset($array['orgId']) && is_numeric($array['orgId']) ? (int) $array['orgId'] : null,
            isset($array['familyId']) && $array['familyId'] !== '' ? (string) $array['familyId'] : null,
            $this->dateFormatterService->getDateTimeOrNull($array['rotatedAt'] ?? null),
            isset($array['parentId']) && is_numeric($array['parentId']) ? (int) $array['parentId'] : null,
            $this->dateFormatterService->getDateTimeOrNull($array['reissuedAt'] ?? null),
            isset($array['attemptHash']) && $array['attemptHash'] !== '' ? (string) $array['attemptHash'] : null,
        );
    }
}
