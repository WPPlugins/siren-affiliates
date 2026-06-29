<?php

namespace Siren\Engagements\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Engagements\Core\Models\Engagement;

class EngagementAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    /**
     * Converts an Engagement model to its array representation for storage or transmission.
     *
     * @param Engagement $model The engagement model to convert.
     * @return array<string, mixed> Array containing engagement data with keys: id, opportunityId, programId, collaboratorId, score, status, dateCreated, dateModified.
     *
     * @see toModel()
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'opportunityId' => $model->getOpportunityId(),
            'programId' => $model->getProgramId(),
            'collaboratorId' => $model->getCollaboratorId(),
            'score' => $model->getScore(),
            'status' => $model->getStatus(),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
            'dateModified' => $this->dateFormatterService->getDateStringOrNull($model->getModifiedDate())
        ];
    }

    /**
     * Converts an array of engagement data into an Engagement model instance.
     *
     * @param array<string, mixed> $array Array containing engagement data with keys: id, opportunityId, programId, collaboratorId, score, status, dateCreated, dateModified.
     * @return Engagement The constructed engagement model.
     *
     * @see toArray()
     */
    public function toModel(array $array): DataModel
    {
        return new Engagement(
            Arr::get($array, 'id'),
            Arr::get($array, 'opportunityId'),
            Arr::get($array, 'programId'),
            Arr::get($array, 'collaboratorId'),
            Arr::get($array, 'score'),
            Arr::get($array, 'status'),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateCreated')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateModified'))
        );
    }
}