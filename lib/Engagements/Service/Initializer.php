<?php

namespace Siren\Engagements\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Engagements\Core\Datastores\Engagement\EngagementDatastore;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore as EngagementDatastoreInterface;
use Siren\Engagements\Core\Events\EngagementResolverRegistryInitiated;
use Siren\Engagements\Core\Events\EngagementTriggerRegistryInitiated;
use Siren\Engagements\Core\Interfaces\EngagementCalculationStrategyProviderService as EngagementCalculationStrategyProviderServiceInterface;
use Siren\Engagements\Core\Interfaces\EngagementTriggerStrategyProviderService as EngagementStrategyProviderServiceInterface;
use Siren\Engagements\Core\Interfaces\ProgramEligibilityResolverProviderService as ProgramEligibilityResolverProviderServiceInterface;
use Siren\Engagements\Core\Listeners\RegisterCoreEngagementTriggerStrategies;
use Siren\Engagements\Service\Listeners\RegisterExtendedEngagementResolvers;
use Siren\Engagements\Service\Services\EngagementCalculationStrategyProviderService;
use Siren\Engagements\Service\Services\EngagementTriggerStrategyProviderService;
use Siren\Engagements\Service\Services\ProgramEligibilityResolverProviderService;
use Siren\Utilities\Core\Events\UtilitiesInfoRequested;
use Siren\Utilities\Core\Events\StatusReportRequested;
use Siren\Engagements\Service\Listeners\RegisterEngagementsUtilitiesCounts;
use Siren\Engagements\Service\Listeners\RegisterEngagementStatusContributors;

final class Initializer implements HasClassDefinitions, HasListeners
{
    public function getClassDefinitions(): array
    {
        return [
            EngagementDatastore::class => EngagementDatastoreInterface::class,
            EngagementTriggerStrategyProviderService::class => EngagementStrategyProviderServiceInterface::class,
            ProgramEligibilityResolverProviderService::class => ProgramEligibilityResolverProviderServiceInterface::class,
            EngagementCalculationStrategyProviderService::class => EngagementCalculationStrategyProviderServiceInterface::class,
        ];
    }

    public function getListeners(): array
    {
        return [
            EngagementTriggerRegistryInitiated::class => RegisterCoreEngagementTriggerStrategies::class,
            EngagementResolverRegistryInitiated::class => RegisterExtendedEngagementResolvers::class,
            StatusReportRequested::class => [
                RegisterEngagementStatusContributors::class,
            ],
            UtilitiesInfoRequested::class => [
                RegisterEngagementsUtilitiesCounts::class,
            ],
        ];
    }

}