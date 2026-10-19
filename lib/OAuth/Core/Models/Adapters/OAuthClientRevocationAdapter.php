<?php

namespace Siren\OAuth\Core\Models\Adapters;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\OAuth\Core\Models\OAuthClientRevocation;

/**
 * @implements ModelAdapter<OAuthClientRevocation>
 */
class OAuthClientRevocationAdapter implements ModelAdapter
{
    public function __construct(protected DateFormatterService $dates)
    {
    }

    /**
     * @param OAuthClientRevocation $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'clientId' => $model->getClientId(),
            'orgId' => $model->getOrgId(),
            'revokedAt' => $this->dates->getDateStringOrNull($model->getRevokedAt()),
            'reauthorizedAt' => $this->dates->getDateStringOrNull($model->getReauthorizedAt()),
            'dateCreated' => $this->dates->getDateStringOrNull($model->getCreatedDate()),
        ];
    }

    /**
     * @param array<string, mixed> $array
     */
    public function toModel(array $array): DataModel
    {
        return new OAuthClientRevocation(
            (int) ($array['id'] ?? 0),
            (string) ($array['clientId'] ?? ''),
            (int) ($array['orgId'] ?? 0),
            $this->dates->getDateTimeOrNull($array['revokedAt'] ?? null) ?? new DateTime(),
            $this->dates->getDateTimeOrNull($array['reauthorizedAt'] ?? null),
            $this->dates->getDateTimeOrNull($array['dateCreated'] ?? null),
        );
    }
}
