<?php

namespace Siren\EngineActivity\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\HasTaskHandlers;
use Siren\EngineActivity\Core\Datastores\EngineActivityPeriod\EngineActivityPeriodDatastore;
use Siren\EngineActivity\Core\Datastores\EngineActivityPeriod\Interfaces\EngineActivityPeriodDatastoreHandler;
use Siren\EngineActivity\Core\Interfaces\EngineActivityPeriodDatastore as EngineActivityPeriodDatastoreInterface;
use Siren\EngineActivity\Core\Interfaces\PausedIngestQueue;
use Siren\EngineActivity\Core\Interfaces\PlanlessUsageTerms;
use Siren\EngineActivity\Service\Providers\NoPlanlessUsageTerms;
use Siren\EngineActivity\Core\Tasks\SweepPausedIngests;
use Siren\EngineActivity\Service\Handlers\HandleSweepPausedIngests;
use Siren\EngineActivity\Service\Services\DurablePausedIngestQueue;
use Siren\EngineActivity\Service\Listeners\RegisterPausedIngestConsumer;
use Siren\Queues\Core\Events\QueueConsumersRequested;
use Siren\EngineActivity\Service\Datastores\EngineActivityPeriod\EngineActivityPeriodDatabaseHandler;
use Siren\EngineActivity\Service\Listeners\RecordEngineActivityOnEngagementsTriggered;
use Siren\EngineActivity\Service\Listeners\RecordEngineActivityOnMetricsTriggered;
use Siren\EngineActivity\Service\Rest\GetEngineActivityUsage;
use Siren\EngineActivity\Service\Rest\GetEngineActivityUsageReport;
use Siren\Engagements\Core\Events\EngagementsTriggered;
use Siren\Metrics\Core\Events\MetricsTriggered;

/**
 * Wires the engine-activity meter: the per-org monthly count of billable
 * engine activity (engagements + metric computations) that Cloud plans are
 * priced on.
 *
 * SaaS-only by registration: only the SaaS application loads this
 * initializer, so single-tenant WordPress installs never count activity —
 * there is nothing to bill there.
 *
 * Also keeps the events a paused org receives, for replay once the engine
 * resumes, in a durable queue that {@see \Siren\EngineActivity\Service\Services\PausedIngestConsumer}
 * drains. This binding replaces the queue that keeps nothing, which the
 * Events initializer binds for every platform.
 *
 * @see \Siren\EngineActivity\Service\Services\EngineActivityRecorderService
 * @see \Siren\EngineActivity\Service\Services\EngineActivityUsageService
 */
final class Initializer implements HasClassDefinitions, HasListeners, HasControllers, HasTaskHandlers
{
    /**
     * @inheritDoc
     */
    public function getClassDefinitions(): array
    {
        return [
            EngineActivityPeriodDatabaseHandler::class => EngineActivityPeriodDatastoreHandler::class,
            EngineActivityPeriodDatastore::class => EngineActivityPeriodDatastoreInterface::class,
            DurablePausedIngestQueue::class => PausedIngestQueue::class,
            NoPlanlessUsageTerms::class => PlanlessUsageTerms::class,
        ];
    }

    /**
     * @inheritDoc
     *
     * @return array<class-string, class-string>
     */
    public function getTaskHandlers(): array
    {
        return [
            SweepPausedIngests::class => HandleSweepPausedIngests::class,
        ];
    }

    /**
     * @inheritDoc
     *
     * @return array<class-string, class-string>
     */
    public function getListeners(): array
    {
        return [
            EngagementsTriggered::class => RecordEngineActivityOnEngagementsTriggered::class,
            MetricsTriggered::class => RecordEngineActivityOnMetricsTriggered::class,
            // The paused org's events replay from its durable queue.
            QueueConsumersRequested::class => RegisterPausedIngestConsumer::class,
        ];
    }

    /**
     * @inheritDoc
     */
    public function getControllers(): array
    {
        return [
            GetEngineActivityUsage::class,
            GetEngineActivityUsageReport::class,
        ];
    }
}
