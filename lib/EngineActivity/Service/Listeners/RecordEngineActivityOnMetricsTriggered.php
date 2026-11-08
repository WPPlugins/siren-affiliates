<?php

namespace Siren\EngineActivity\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Core\Services\OccurredAtContext;
use Siren\Reporting\Service\Services\RollupWrites;
use Siren\EngineActivity\Core\Enums\EngineActivityTypes;
use Siren\EngineActivity\Service\Services\EngineActivityRecorderService;
use Siren\Metrics\Core\Events\MetricsTriggered;

/**
 * Counts computed metrics into the org's monthly engine-activity meter.
 *
 * Each metric computation is one billable activity unit, counted at the
 * moment it happens — the computation itself is the billable engine work.
 * Work done for an event counts toward the month the event happened in, as
 * its engagements do ({@see OccurredAtContext}).
 *
 * Recording failures are logged and swallowed: the meter must never break
 * the engine work it is counting. It writes once that work is saved, because
 * on Siren Cloud a failed write undoes the unit of work it runs in, caught or
 * not.
 *
 * @implements CanHandle<MetricsTriggered>
 */
class RecordEngineActivityOnMetricsTriggered implements CanHandle
{
    protected EngineActivityRecorderService $recorder;
    protected LoggerStrategy $logger;

    protected RollupWrites $rollups;

    public function __construct(
        EngineActivityRecorderService $recorder,
        LoggerStrategy $logger,
        RollupWrites $rollups,
        protected ?OccurredAtContext $occurredAt = null
    ) {
        $this->recorder = $recorder;
        $this->logger = $logger;
        $this->rollups = $rollups;
    }

    /**
     * @inheritDoc
     *
     * @param Event $event Redeclared wide so the runtime type guard below
     *                     stays meaningful — event dispatch is keyed by event
     *                     id, but the guard keeps this safe if that changes.
     */
    public function handle(Event $event): void
    {
        if (!$event instanceof MetricsTriggered) {
            return;
        }

        $count = count($event->getMetrics());

        if ($count === 0) {
            return;
        }

        $this->rollups->guard(function () use ($count): void {
            // Read now. The time an event happened is gone by the time the
            // unit it runs in is saved, as a replay's unit outlasts its scope.
            $when = $this->occurredAt?->now();

            $this->rollups->afterSave(function () use ($count, $when): void {
                try {
                    $this->recorder->record(EngineActivityTypes::Metric, $count, $when);
                } catch (\Exception $e) {
                    $this->logger->logException($e);
                }
            });
        });
    }
}
