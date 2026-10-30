<?php

namespace Siren\Programs\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Incentives\Core\Interfaces\IncentiveConfigDatastore;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\Incentives\Core\Interfaces\IncentiveStorageService;

class ProgramsFromConversionTypeService
{
    protected IncentiveStorageService $incentiveStorageService;
    protected ProgramDatastore $programDatastore;
    protected IncentiveConfigDatastore $incentiveConfigDatastore;

    public function __construct(
        IncentiveStorageService         $incentiveTypeRegistryService,
        ProgramDatastore                $collaboratorGroupDatastore,
        IncentiveConfigDatastore        $incentiveConfigDatastore
    )
    {
        $this->incentiveStorageService = $incentiveTypeRegistryService;
        $this->programDatastore = $collaboratorGroupDatastore;
        $this->incentiveConfigDatastore = $incentiveConfigDatastore;
    }

    /**
     * Checks whether a program credits the incoming conversion type.
     */
    public function isConversionTypeSelected(Program $program, string $conversionType): bool
    {
        $configuredTypes = $this->incentiveConfigDatastore->getConfig($program->getId(), 'activeConversionTypes');

        if (!is_string($configuredTypes)) {
            return false;
        }

        $selectedTypes = json_decode($configuredTypes, true);

        return is_array($selectedTypes) && in_array($conversionType, $selectedTypes, true);
    }

    /**
     * Retrieves programs that credit the specified conversion type.
     *
     * An incentive must support the type, and the program must select it.
     *
     * @param string $conversionType The conversion type identifier to filter programs by.
     * @return Program[] Programs that credit the conversion type.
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

        // A program in the trash keeps its settings so it can be restored,
        // but it must not credit anything while it is there.
        return Arr::filter(
            $programs,
            fn(Program $program) => $program->getStatus() !== ProgramAvailabilityService::TRASHED
                && $this->isConversionTypeSelected($program, $conversionType)
        );
    }
}
