<?php

namespace Siren\Metrics\Service;

use Siren\Vendor\PHPNomad\Core\Events\Ready;
use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Update\Interfaces\HasUpdates;
use Siren\Metrics\Core\Listeners\RegisterCoreMetricTriggerStrategies;
use Siren\Metrics\Core\Listeners\RegisterMetricTriggerStrategies;
use Siren\Metrics\Service\Registries\MetricTypeRegistry;
use Siren\Metrics\Service\Services\MetricTypeRegistryService;
use Siren\Metrics\Core\Datastores\Metric\Interfaces\MetricDatastore as MetricDatastoreInterface;
use Siren\Metrics\Core\Datastores\Metric\Interfaces\MetricDatastoreHandler;
use Siren\Metrics\Core\Datastores\Metric\MetricDatastore;
use Siren\Metrics\Core\Events\MetricTypeRegistryInitiated;
use Siren\Metrics\Service\Datastores\Metric\MetricDatabaseDatastoreHandler;
use Siren\Metrics\Service\UpgradeRoutines\InstallMetricService;
use Siren\Metrics\Core\Interfaces\DistributorEligibilityResolverProviderService as DistributorEligibilityResolverProviderServiceInterface;
use Siren\Metrics\Core\Interfaces\MetricCalculationStrategyProviderService as MetricCalculationStrategyProviderServiceInterface;
use Siren\Metrics\Core\Interfaces\MetricTypeRegistry as MetricTypeRegistryInterface;
use Siren\Metrics\Core\Interfaces\MetricTypeStorageService;
use Siren\Metrics\Service\Services\DistributorEligibilityResolverProviderService;
use Siren\Metrics\Service\Services\MetricCalculationStrategyProviderService;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\Utilities\Core\Events\StatusReportRequested;
use Siren\Metrics\Service\Listeners\RegisterMetricsExpectedTables;
use Siren\Metrics\Service\Listeners\RegisterMetricStatusContributors;

final class Initializer implements CanSetContainer, HasClassDefinitions, HasUpdates, HasListeners
{
    use HasSettableContainer;

    public function getClassDefinitions(): array
    {
        return [
            // Metrics
            MetricDatabaseDatastoreHandler::class => MetricDatastoreHandler::class,
            MetricDatastore::class => MetricDatastoreInterface::class,
            MetricTypeRegistryService::class => MetricTypeStorageService::class,
            MetricTypeRegistry::class => MetricTypeRegistryInterface::class,
            DistributorEligibilityResolverProviderService::class => DistributorEligibilityResolverProviderServiceInterface::class,
            MetricCalculationStrategyProviderService::class => MetricCalculationStrategyProviderServiceInterface::class,
        ];
    }

    public function getRoutines(): array
    {
        return [
            InstallMetricService::class
        ];
    }

    public function getListeners(): array
    {
        return [
            MetricTypeRegistryInitiated::class => RegisterCoreMetricTriggerStrategies::class,
            Ready::class => RegisterMetricTriggerStrategies::class,
            StatusReportRequested::class => [
                RegisterMetricStatusContributors::class,
            ],
            ExpectedTablesRequested::class => [
                RegisterMetricsExpectedTables::class,
            ],
        ];
    }
}