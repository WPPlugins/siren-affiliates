<?php

namespace Siren\EngineActivity\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\EngineActivity\Core\Enums\EngineActivityTypes;
use Siren\EngineActivity\Service\Services\EngineActivityRecorderService;
use Siren\Engagements\Core\Events\EngagementsTriggered;

/**
 * Counts triggered engagements into the org's monthly engine-activity meter.
 *
 * Each engagement is one billable activity unit. Engagements are grouped by
 * their created month (the batch normally shares one), matching how an audit
 * recount from the engagements table would bucket them.
 *
 * Recording failures are logged and swallowed: the meter must never break
 * the engine work it is counting. Drift from a swallowed failure is
 * recoverable by recounting from the engagements table.
 *
 * @implements CanHandle<EngagementsTriggered>
 */
class RecordEngineActivityOnEngagementsTriggered implements CanHandle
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
        if (!$event instanceof EngagementsTriggered) {
            return;
        }

        $countsByMonth = [];

        foreach ($event->getEngagements() as $engagement) {
            $month = $engagement->getCreatedDate()->format('Y-m');
            $countsByMonth[$month] = ($countsByMonth[$month] ?? 0) + 1;
        }

        foreach ($countsByMonth as $month => $count) {
            try {
                $this->recorder->record(
                    EngineActivityTypes::Engagement,
                    $count,
                    new \DateTime($month . '-01')
                );
            } catch (\Exception $e) {
                $this->logger->logException($e);
            }
        }
    }
}
