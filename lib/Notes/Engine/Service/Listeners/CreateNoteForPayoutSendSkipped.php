<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fulfillments\Core\Events\PayoutSendSkipped;
use Siren\Notes\Engine\Service\Support\PayoutNoteWords;
use Siren\Notes\Engine\Service\Support\PayoutOutcomeNoteWriter;

/**
 * Says on a payout why Siren did not send it.
 *
 * {@see PayoutSendSkipped} fires once for each payout and reason, so a sweep
 * that holds the same payout back again writes nothing.
 *
 * @see \Siren\Notes\Engine\Service\Listeners\RegisterPayoutOutcomeNoteBlueprints
 * @implements CanHandle<PayoutSendSkipped>
 */
class CreateNoteForPayoutSendSkipped implements CanHandle
{
    public const KEY = 'payout_send_skipped';

    public function __construct(protected PayoutOutcomeNoteWriter $writer)
    {
    }

    /**
     * @param PayoutSendSkipped $event
     */
    public function handle(Event $event): void
    {
        $payout = $event->getPayout();

        $this->writer->writeForPayout(self::KEY, $payout, [
            'skipReason' => PayoutNoteWords::skipped($event->getReason(), $payout->getCurrency()),
        ], $event->getActor());
    }
}
