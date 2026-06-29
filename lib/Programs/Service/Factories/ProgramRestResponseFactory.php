<?php

namespace Siren\Programs\Service\Factories;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\CanConvertModelToArray;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Programs\Core\Models\Adapters\ProgramAdapter;
use Siren\Programs\Core\Models\Program;
use Siren\Incentives\Core\Interfaces\IncentiveResolverStorageService;
use Siren\Incentives\Core\Interfaces\IncentiveStorageService;

/**
 * @extends CanConvertModelToArray<Program>
 */
class ProgramRestResponseFactory implements CanConvertModelToArray
{
    protected ProgramAdapter $adapter;
    protected IncentiveResolverStorageService $incentiveResolvers;
    protected IncentiveStorageService $incentives;

    public function __construct(ProgramAdapter $adapter, IncentiveResolverStorageService $incentiveResolverStorageService, IncentiveStorageService $incentiveStorageService)
    {
        $this->incentives = $incentiveStorageService;
        $this->incentiveResolvers = $incentiveResolverStorageService;
        $this->adapter = $adapter;
    }

    /**
     * @param $type
     * @return array
     */
    protected function getIncentiveResolverType($type): array
    {
        $resolvedType = $this->incentiveResolvers->get($type);

        if($resolvedType) {
            return ['id' => $resolvedType::getId(), 'name' => $resolvedType::getName()];
        }else{
            return ['id' => $type, 'name' => "Unknown type - " . $type];
        }
    }

    /**
     * @param $type
     * @return array
     */
    protected function getIncentiveType($type): array
    {
        $resolvedType = $this->incentives->get($type);

        if($resolvedType) {
            return ['id' => $resolvedType::getId(), 'name' => $resolvedType::getName()];
        }else{
            return ['id' => $type, 'name' => "Unknown type - " . $type];
        }
    }

    /**
     * Converts a Program model to an enriched array suitable for REST API responses.
     *
     * Extends the base adapter conversion by resolving incentive type and resolver type IDs into objects containing both ID and human-readable name.
     *
     * @param Program $model The Program model to convert
     * @return array Program data with enriched incentive type and resolver type information
     */
    public function toArray(DataModel $model): array
    {
        $result = $this->adapter->toArray($model);

        $result['incentiveResolverType'] = $this->getIncentiveResolverType($model->getIncentiveResolverType());
        $result['incentiveType'] = $this->getIncentiveType($model->getIncentiveType());

        return $result;
    }
}