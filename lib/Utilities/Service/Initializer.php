<?php

namespace Siren\Utilities\Service;

use Siren\Utilities\Core\Interfaces\UtilitiesExposurePolicy;
use Siren\Utilities\Service\Policies\FullUtilitiesExposure;
use Siren\Vendor\PHPNomad\Core\Events\ItemLogged;
use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\HasTaskHandlers;
use Siren\Vendor\PHPNomad\Update\Interfaces\HasUpdates;
use Siren\Utilities\Core\Datastores\LogEntry\Interfaces\LogEntryDatastore;
use Siren\Utilities\Core\Tasks\PruneLogEntries;
use Siren\Utilities\Service\Handlers\HandlePruneLogEntries;
use Siren\Utilities\Service\UpgradeRoutines\InstallUtilitiesService;
use Siren\Utilities\Service\UpgradeRoutines\InstallMomentsTable;
use Siren\Utilities\Core\Events\UtilitiesInfoRequested;
use Siren\Utilities\Core\Events\StatusReportRequested;
use Siren\Utilities\Service\Datastores\LogEntry\LogEntryDatabaseDatastoreHandler;
use Siren\Utilities\Service\Listeners\LogToSirenDatastore;
use Siren\Utilities\Service\Listeners\RegisterCoreUtilitiesContributors;
use Siren\Utilities\Service\Listeners\RegisterCoreStatusContributors;
use Siren\Utilities\Service\Listeners\RegisterRepairJobExecutor;
use Siren\Utilities\Service\Rest\ExportUtilitiesLogs;
use Siren\Utilities\Service\Services\FatalErrorCapture;
use Siren\Utilities\Service\Rest\GetUtilitiesInfo;
use Siren\Utilities\Service\Rest\GetUtilitiesLogs;
use Siren\Utilities\Service\Rest\GetUtilitiesStatus;
use Siren\Utilities\Service\Rest\ListRepairs;
use Siren\Utilities\Service\Rest\RunRepair;
use Siren\Utilities\Service\Rest\GetAdminNotices;
use Siren\Utilities\Service\Rest\DismissAdminNotice;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\Utilities\Service\Listeners\RegisterUtilitiesExpectedTables;
use Siren\Jobs\Core\Events\JobExecutorRegistryInitiated;

/**
 * Service-layer initializer for the Utilities domain.
 *
 * Registers the Utilities REST endpoints, the baseline contributor that
 * broadcasts Siren core info into {@see UtilitiesInfoRequested}, and the
 * listener that captures every ItemLogged event into the database-backed
 * log table. Platform layers (WordPress, SaaS) add additional contributors
 * via their own initializers.
 */
final class Initializer implements CanSetContainer, HasClassDefinitions, HasControllers, HasListeners, HasTaskHandlers, HasUpdates, Loadable
{
    use HasSettableContainer;

    /**
     * @return array<class-string, class-string>
     */
    public function getClassDefinitions(): array
    {
        return [
            LogEntryDatabaseDatastoreHandler::class => LogEntryDatastore::class,
            // WordPress shows every repair and server detail, as it always
            // has. Siren Cloud binds its own policy over this one.
            FullUtilitiesExposure::class => UtilitiesExposurePolicy::class,
            // Siren Cloud counts a list's days in the organization's zone instead.
            \Siren\Core\Service\Services\UtcListTimeZone::class => \Siren\Core\Interfaces\ListTimeZone::class,
            \Siren\Core\Service\Services\NoAttributedSales::class => \Siren\Core\Interfaces\AttributedSales::class,
        ];
    }

    public function getControllers(): array
    {
        return [
            GetUtilitiesInfo::class,
            // Literal /logs/export before /logs so the list route doesn't greedy-match it.
            ExportUtilitiesLogs::class,
            GetUtilitiesLogs::class,
            GetUtilitiesStatus::class,
            // Literal /repairs registers before /repairs/{id} so it doesn't
            // get greedy-matched away. Job polling lives at /jobs/{jobId} in
            // the Jobs domain — dispatched repairs return a jobId the UI
            // hands off to GET /jobs/{jobId} for progress.
            ListRepairs::class,
            RunRepair::class,
            // The notices the admin screens show, such as programs an
            // upgrade found that need a look, and their dismissal.
            GetAdminNotices::class,
            DismissAdminNotice::class,
        ];
    }

    /** @return array<class-string, class-string> */
    public function getTaskHandlers(): array
    {
        return [
            // The daily sweep of old log entries. Siren Cloud's schedule
            // dispatches it.
            PruneLogEntries::class => HandlePruneLogEntries::class,
        ];
    }

    public function getListeners(): array
    {
        return [
            UtilitiesInfoRequested::class => RegisterCoreUtilitiesContributors::class,
            StatusReportRequested::class => RegisterCoreStatusContributors::class,
            ItemLogged::class => LogToSirenDatastore::class,
            ExpectedTablesRequested::class => [
                RegisterUtilitiesExpectedTables::class,
            ],
            JobExecutorRegistryInitiated::class => [
                RegisterRepairJobExecutor::class,
            ],
        ];
    }

    /**
     * Eagerly registers the fatal-error capture hooks. Running here (during
     * initializer loading, before siren_ready) ensures we catch fatals that
     * happen during later-loading plugins or request handling.
     */
    public function load(): void
    {
        /** @var FatalErrorCapture $capture */
        $capture = $this->container->get(FatalErrorCapture::class);
        $capture->register();
    }

    /**
     * @return array<class-string>
     */
    public function getRoutines(): array
    {
        return [
            InstallUtilitiesService::class,
            InstallMomentsTable::class,
        ];
    }
}
