<?php

namespace Siren\Organizations\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Organizations\Core\Models\Org;

class OrgAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    public function toArray(DataModel $model): array
    {
        /** @var Org $model */
        return [
            'id' => $model->getId(),
            'name' => $model->getName(),
            'slug' => $model->getSlug(),
            'status' => $model->getStatus(),
            'timeZone' => $model->getTimeZone(),
            // The address only. The storage key is never sent to a browser.
            'logoUrl' => $model->getLogoUrl(),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
            'dateModified' => $this->dateFormatterService->getDateStringOrNull($model->getModifiedDate()),
        ];
    }

    /**
     * Converts an Org model to an array including API credentials.
     *
     * Only use this for privileged responses (e.g., provisioning endpoint).
     *
     * @param Org $model The org model.
     * @return array The org data including apiKey and apiSecret.
     *
     * @see \Siren\SaaS\Rest\ProvisionOrg
     */
    public function toArrayWithSecrets(Org $model): array
    {
        return array_merge($this->toArray($model), [
            'apiKey' => $model->getApiKey(),
            'apiSecret' => $model->getApiSecret(),
        ]);
    }

    public function toModel(array $array): DataModel
    {
        return new Org(
            (int) Arr::get($array, 'id'),
            Arr::get($array, 'name', ''),
            Arr::get($array, 'slug', ''),
            Arr::get($array, 'status', 'active'),
            Arr::get($array, 'apiKey', ''),
            Arr::get($array, 'apiSecret', ''),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateCreated')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateModified')),
            (string) (Arr::get($array, 'timeZone') ?? Org::DEFAULT_TIME_ZONE),
            Arr::get($array, 'logoKey'),
            Arr::get($array, 'logoUrl')
        );
    }
}
