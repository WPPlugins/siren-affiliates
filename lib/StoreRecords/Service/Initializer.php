<?php

namespace Siren\StoreRecords\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Jobs\Core\Events\JobExecutorRegistryInitiated;
use Siren\StoreRecords\Core\Events\StoreIdentityRecorded;
use Siren\StoreRecords\Core\Interfaces\ReportedIntegrations;
use Siren\StoreRecords\Core\Interfaces\StoreRecordKinds;
use Siren\StoreRecords\Service\Listeners\RegisterStoreRecordJobExecutors;
use Siren\StoreRecords\Service\Listeners\SuggestMergesForRecordedIdentity;
use Siren\StoreRecords\Service\Services\ConfigReportedIntegrations;
use Siren\StoreRecords\Service\Services\StoreRecordKindRegistryService;

/**
 * The parts every kind of store record shares: the kind registry, the
 * identity service, merge suggestions and their backfill, merge and split,
 * and the record capability service.
 *
 * Each kind registers itself on
 * {@see \Siren\StoreRecords\Core\Events\StoreRecordKindRegistryInitiated}.
 * Each platform binds {@see \Siren\StoreRecords\Core\Interfaces\PropertyFeatureSource}:
 * WordPress to its active extensions, Siren Cloud to each Property's
 * connections and its site's report.
 */
final class Initializer implements HasClassDefinitions, HasListeners
{
    public function getClassDefinitions(): array
    {
        return [
            StoreRecordKindRegistryService::class => StoreRecordKinds::class,
            ConfigReportedIntegrations::class => ReportedIntegrations::class,
        ];
    }

    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        return [
            StoreIdentityRecorded::class => [SuggestMergesForRecordedIdentity::class],
            JobExecutorRegistryInitiated::class => [RegisterStoreRecordJobExecutors::class],
        ];
    }
}
