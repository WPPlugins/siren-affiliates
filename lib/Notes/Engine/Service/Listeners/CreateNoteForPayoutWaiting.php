<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fulfillments\Core\Events\PayoutStartedWaiting;
use Siren\Notes\Engine\Service\Support\PayoutNoteWords;
use Siren\Notes\Engine\Service\Support\PayoutOutcomeNoteWriter;

/**
 * Says on a payout that it is waiting on its collaborator, and for what.
 *
 * {@see PayoutStartedWaiting} fires when the payout's stored waiting reason
 * changes, so a scheduled sweep that finds the same wait raises nothing and
 * this writes nothing.
 *
 * @see \Siren\Notes\Engine\Service\Listeners\RegisterPayoutOutcomeNoteBlueprints
 * @see \Siren\Fulfillments\Core\Models\PayoutActor Who the note names, carried by the event.
 * @implements CanHandle<PayoutStartedWaiting>
 */
class CreateNoteForPayoutWaiting implements CanHandle
{
    public const KEY = 'payout_waiting';

    public function __construct(protected PayoutOutcomeNoteWriter $writer)
    {
    }

    /**
     * @param PayoutStartedWaiting $event
     */
    public function handle(Event $event): void
    {
        $payout = $event->getPayout();

        $this->writer->writeForPayout(self::KEY, $payout, [
            'waitingFor' => PayoutNoteWords::waitingFor($payout->getWaitingReason()),
        ], $event->getActor());
    }
}
