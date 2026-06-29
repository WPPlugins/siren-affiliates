<?php

namespace Siren\Programs\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\Incentives\Core\Interfaces\IncentiveStorageService;

class ProgramsFromConversionTypeService
{
    protected IncentiveStorageService $incentiveStorageService;
    protected ProgramDatastore $programDatastore;

    public function __construct(
        IncentiveStorageService         $incentiveTypeRegistryService,
        ProgramDatastore                $collaboratorGroupDatastore
    )
    {
        $this->incentiveStorageService = $incentiveTypeRegistryService;
        $this->programDatastore = $collaboratorGroupDatastore;
    }

    /**
     * Retrieves all programs that support the specified conversion type.
     *
     * This method queries the incentive storage service to find incentive types that support the given conversion 
     * type, then returns all programs that use any of those incentive types. If no matching incentive types are 
     * found, an empty array is returned.
     *
     * @param string $conversionType The conversion type identifier to filter programs by.
     * @return Program[] An array of Program instances that support the conversion type, or an empty array if none found.
     * @throws DatastoreErrorException If a datastore operation error occurs.
     */
    public function getProgramsForConversionType(string $conversionType): array
    {
        // Get incentives from incentive type registry
        $incentiveTypes = Arr::pluck(
            $this->incentiveStorageService->getIncentivesForConversionType($conversionType),
            'id'
        );

        if (empty($incentiveTypes)) {
            return [];
        }

        // Get every program that has any of these incentive types.
        /** @var Program[] $programs */
        $programs = $this
            ->programDatastore
            ->andWhere([['column' => 'incentiveType', 'operator' => 'IN', 'value' => $incentiveTypes]]);

        return $programs;
    }
}