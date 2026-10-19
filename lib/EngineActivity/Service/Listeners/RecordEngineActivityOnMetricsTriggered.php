<?php

namespace Siren\EngineActivity\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\EngineActivity\Core\Enums\EngineActivityTypes;
use Siren\EngineActivity\Service\Services\EngineActivityRecorderService;
use Siren\Metrics\Core\Events\MetricsTriggered;

/**
 * Counts computed metrics into the org's monthly engine-activity meter.
 *
 * Each metric computation is one billable activity unit, counted at the
 * moment it happens — the computation itself is the billable engine work.
 *
 * Recording failures are logged and swallowed: the meter must never break
 * the engine work it is counting.
 *
 * @implements CanHandle<MetricsTriggered>
 */
class RecordEngineActivityOnMetricsTriggered implements CanHandle
{
    protected EngineActivityRecorderService $recorder;
    protected LoggerStrategy $logger;

    public function __construct(EngineActivityRecorderService $recorder, LoggerStrategy $logger)
    {
        $this->recorder = $recorder;
        $this->logger = $logger;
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

        try {
            $this->recorder->record(EngineActivityTypes::Metric, $count);
        } catch (\Exception $e) {
            $this->logger->logException($e);
        }
    }
}
