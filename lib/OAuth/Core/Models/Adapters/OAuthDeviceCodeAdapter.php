<?php

namespace Siren\OAuth\Core\Models\Adapters;

use DateTime;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\OAuth\Core\Models\OAuthDeviceCode;

/**
 * @implements ModelAdapter<OAuthDeviceCode>
 */
class OAuthDeviceCodeAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    /**
     * @param OAuthDeviceCode $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'deviceCodeHash' => $model->getDeviceCodeHash(),
            'userCode' => $model->getUserCode(),
            'clientId' => $model->getClientId(),
            'scopes' => $model->getScopes(),
            'expiresAt' => $this->dateFormatterService->getDateStringOrNull($model->getExpiresAt()),
            'pollingInterval' => $model->getInterval(),
            'status' => $model->getStatus(),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
        ];
    }

    /**
     * @param array<string, mixed> $array
     */
    public function toModel(array $array): DataModel
    {
        return new OAuthDeviceCode(
            (int) ($array['id'] ?? 0),
            (string) ($array['deviceCodeHash'] ?? ''),
            (string) ($array['userCode'] ?? ''),
            (string) ($array['clientId'] ?? ''),
            (string) ($array['scopes'] ?? '[]'),
            $this->dateFormatterService->getDateTimeOrNull($array['expiresAt'] ?? null),
            (int) ($array['pollingInterval'] ?? 5),
            (string) ($array['status'] ?? 'pending'),
            $this->dateFormatterService->getDateTimeOrNull($array['dateCreated'] ?? null),
        );
    }
}
