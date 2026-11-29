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
use Siren\Jobs\Core\Events\JobExecutorRegistryInitiated;
use Siren\Jobs\Service\Listeners\RegisterJobsExpectedTables;
use Siren\Jobs\Service\Listeners\RegisterSendEmailJobExecutor;
use Siren\Jobs\Service\Rest\GetJob;
use Siren\Jobs\Service\Rest\ListJobs;
use Siren\Jobs\Core\Interfaces\JobClock;
use Siren\Jobs\Service\Services\SystemJobClock;
use Siren\Jobs\Service\UpgradeRoutines\AddJobQueuedCountIndex;
use Siren\Jobs\Service\UpgradeRoutines\AddJobClaimColumns;
use Siren\Jobs\Service\UpgradeRoutines\AddJobRetryColumns;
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
 * It also ships one job type of its own, `send_email`
 * ({@see \Siren\Jobs\Service\Executors\SendEmailJobExecutor}), so any
 * domain can queue an email instead of sending it inline.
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
            SystemJobClock::class => JobClock::class,
        ];
    }

    /** @return array<class-string> */
    public function getControllers(): array
    {
        return [
            ListJobs::class,
            GetJob::class,
        ];
    }

    /** @return array<class-string, class-string> */
    public function getTaskHandlers(): array
    {
        return [
            JobTask::class => JobTaskHandler::class,
            // The daily sweep of old finished jobs runs from WordPress's own
            // cron. Siren Cloud's schedule dispatches it as a task, whose
            // handler only Cloud registers in its own initializers.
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
            // The one job type the framework ships: an email, sent and
            // retried on behalf of whichever domain queued it.
            JobExecutorRegistryInitiated::class => [
                RegisterSendEmailJobExecutor::class,
            ],
        ];
    }

    /** @return array<class-string> */
    public function getRoutines(): array
    {
        return [
            InstallJobsService::class,
            AddJobRetryColumns::class,
            AddJobQueuedCountIndex::class,
            AddJobClaimColumns::class,
        ];
    }
}
