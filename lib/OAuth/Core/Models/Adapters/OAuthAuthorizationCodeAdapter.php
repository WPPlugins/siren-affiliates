<?php

namespace Siren\OAuth\Core\Models\Adapters;

use DateTime;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\OAuth\Core\Models\OAuthAuthorizationCode;

/**
 * @implements ModelAdapter<OAuthAuthorizationCode>
 */
class OAuthAuthorizationCodeAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    /**
     * @param OAuthAuthorizationCode $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'codeHash' => $model->getCodeHash(),
            'clientId' => $model->getClientId(),
            'redirectUri' => $model->getRedirectUri(),
            'scopes' => $model->getScopes(),
            'codeChallenge' => $model->getCodeChallenge(),
            'codeChallengeMethod' => $model->getCodeChallengeMethod(),
            'resourceUri' => $model->getResourceUri(),
            'expiresAt' => $this->dateFormatterService->getDateStringOrNull($model->getExpiresAt()),
            'used' => $model->getUsed(),
            'orgId' => $model->getOrgId(),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
        ];
    }

    /**
     * @param array<string, mixed> $array
     */
    public function toModel(array $array): DataModel
    {
        return new OAuthAuthorizationCode(
            (int) ($array['id'] ?? 0),
            (string) ($array['codeHash'] ?? ''),
            (string) ($array['clientId'] ?? ''),
            (string) ($array['redirectUri'] ?? ''),
            (string) ($array['scopes'] ?? '[]'),
            (string) ($array['codeChallenge'] ?? ''),
            (string) ($array['codeChallengeMethod'] ?? 'S256'),
            isset($array['resourceUri']) ? (string) $array['resourceUri'] : null,
            $this->dateFormatterService->getDateTimeOrNull($array['expiresAt'] ?? null),
            (int) ($array['used'] ?? 0),
            $this->dateFormatterService->getDateTimeOrNull($array['dateCreated'] ?? null),
            isset($array['orgId']) && is_numeric($array['orgId']) ? (int) $array['orgId'] : null,
        );
    }
}
