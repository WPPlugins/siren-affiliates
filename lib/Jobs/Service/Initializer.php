<?php

namespace Siren\Jobs\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\HasTaskHandlers;
use Siren\Vendor\PHPNomad\Update\Interfaces\HasUpdates;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\Jobs\Core\Datastores\Job\Interfaces\JobDatastore;
use Siren\Jobs\Core\Tasks\JobTask;
use Siren\Jobs\Service\Datastores\Job\JobDatabaseDatastoreHandler;
use Siren\Jobs\Service\Handlers\JobTaskHandler;
use Siren\Jobs\Service\Listeners\RegisterJobsExpectedTables;
use Siren\Jobs\Service\Rest\GetJob;
use Siren\Jobs\Service\UpgradeRoutines\InstallJobsService;

/**
 * Service-tier initializer for the Jobs domain.
 *
 * The Jobs domain owns the framework — table, lifecycle service, task
 * handler, executor registry — and the generic GET /jobs/{jobId}
 * polling endpoint that any executor's domain can hand callers off to.
 * Per-type access dispatch keeps the polling endpoint type-safe without
 * coupling the framework to specific access policies (each
 * {@see \Siren\Jobs\Core\Interfaces\JobExecutor} declares its own
 * access class via {@see \Siren\Jobs\Core\Interfaces\JobExecutor::getAccessClass()}).
 *
 * Domain-tier initializers (Recipes, Utilities, future Telemetry, ...)
 * still own dispatch and any richer per-domain projections (e.g.
 * /recipes/imports/{jobId} returns a recipe-shaped envelope), and
 * contribute executors via listeners on
 * {@see \Siren\Jobs\Core\Events\JobExecutorRegistryInitiated}.
 */
final class Initializer implements CanSetContainer, HasClassDefinitions, HasControllers, HasListeners, HasTaskHandlers, HasUpdates
{
    use HasSettableContainer;

    /** @return array<class-string, class-string> */
    public function getClassDefinitions(): array
    {
        return [
            JobDatabaseDatastoreHandler::class => JobDatastore::class,
        ];
    }

    /** @return array<class-string> */
    public function getControllers(): array
    {
        return [
            GetJob::class,
        ];
    }

    /** @return array<class-string, class-string> */
    public function getTaskHandlers(): array
    {
        return [
            JobTask::class => JobTaskHandler::class,
        ];
    }

    /**
     * The Jobs domain hooks Utilities' ExpectedTablesRequested so the
     * Status & Repair tab can report on the jobs table — every domain
     * that owns a table contributes here so ops get one consolidated
     * health view.
     *
     * @return array<class-string, class-string[]>
     */
    public function getListeners(): array
    {
        return [
            ExpectedTablesRequested::class => [
                RegisterJobsExpectedTables::class,
            ],
        ];
    }

    /** @return array<class-string> */
    public function getRoutines(): array
    {
        return [
            InstallJobsService::class,
        ];
    }
}
