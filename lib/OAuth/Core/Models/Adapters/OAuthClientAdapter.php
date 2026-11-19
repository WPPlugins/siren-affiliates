<?php

namespace Siren\OAuth\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\OAuth\Core\Models\OAuthClient;

/**
 * @implements ModelAdapter<OAuthClient>
 */
class OAuthClientAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    /**
     * @param OAuthClient $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'clientId' => $model->getClientId(),
            'clientSecretHash' => $model->getClientSecretHash(),
            'clientName' => $model->getClientName(),
            'redirectUris' => $model->getRedirectUris(),
            'grantTypes' => $model->getGrantTypes(),
            'tokenEndpointAuthMethod' => $model->getTokenEndpointAuthMethod(),
            'scopes' => $model->getScopes(),
            'status' => $model->getStatus(),
            'trusted' => $model->isTrusted() ? 1 : 0,
            'dateUpdated' => $this->dateFormatterService->getDateStringOrNull($model->getDateUpdated()),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
            'softwareId' => $model->getSoftwareId(),
        ];
    }

    /**
     * @param array<string, mixed> $array
     */
    public function toModel(array $array): DataModel
    {
        return new OAuthClient(
            (int) ($array['id'] ?? 0),
            (string) ($array['clientId'] ?? ''),
            isset($array['clientSecretHash']) ? (string) $array['clientSecretHash'] : null,
            (string) ($array['clientName'] ?? ''),
            (string) ($array['redirectUris'] ?? '[]'),
            (string) ($array['grantTypes'] ?? '["authorization_code"]'),
            (string) ($array['tokenEndpointAuthMethod'] ?? 'none'),
            (string) ($array['scopes'] ?? '[]'),
            (string) ($array['status'] ?? 'active'),
            (bool) ($array['trusted'] ?? false),
            $this->dateFormatterService->getDateTimeOrNull($array['dateUpdated'] ?? null),
            $this->dateFormatterService->getDateTimeOrNull($array['dateCreated'] ?? null),
            isset($array['softwareId']) ? (string) $array['softwareId'] : null,
        );
    }
}
