<?php

namespace Siren\Opportunities\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Opportunities\Core\Models\Opportunity;

class OpportunityAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    /**
     * @param Opportunity $model
     * @return array {id:int, status:string, lastTriggered:string, dateCreated:string, dateModified:string}
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'status' => $model->getStatus(),
            'lastTriggered' => $this->dateFormatterService->getDateStringOrNull($model->getLastTriggered()),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
            'dateModified' => $this->dateFormatterService->getDateStringOrNull($model->getModifiedDate()),
        ];
    }

    /**
     * @param $array array {id:int, status:string, lastTriggered:string, dateCreated:string, dateModified:string}
     * @return Opportunity
     */
    public function toModel(array $array): DataModel
    {
        return new Opportunity(
            Arr::get($array, 'id'),
            Arr::get($array, 'status'),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'lastTriggered')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateCreated')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateModified'))
        );
    }
}