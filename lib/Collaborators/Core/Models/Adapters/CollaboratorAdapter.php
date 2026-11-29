<?php

namespace Siren\Collaborators\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Models\Collaborator;

class CollaboratorAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    /**
     * @param Collaborator $model
     * @return array
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'email' => $model->getEmail(),
            'fullName' => $model->getFullName(),
            'nickname' => $model->getNickname(),
            'status' => $model->getStatus(),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
            'dateModified' => $this->dateFormatterService->getDateStringOrNull($model->getModifiedDate()),
        ];
    }

    /**
     * @param $array array
     * @return Collaborator
     */
    public function toModel(array $array): DataModel
    {
        return new Collaborator(
            (int) Arr::get($array, 'id'),
            // A field the record does not carry reads as empty. A store that
            // only maps an account to a collaborator is told their id and
            // nothing else, and its checkout reads only the id.
            (string) (Arr::get($array, 'status') ?? ''),
            (string) (Arr::get($array, 'fullName') ?? ''),
            (string) (Arr::get($array, 'nickname') ?? ''),
            (string) (Arr::get($array, 'email') ?? ''),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateCreated')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateModified')),
            ($paysMoney = Arr::get($array, 'paysMoney')) === null ? null : (bool) $paysMoney
        );
    }
}