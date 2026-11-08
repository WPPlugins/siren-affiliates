<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Notes\Engine\Service\Support\PayoutNoteWords;
use Siren\Notes\Engine\Service\Support\PayoutOutcomeNoteWriter;

/**
 * Says on a payout that it failed, with the reason the provider gave.
 *
 * {@see \Siren\Fulfillments\Core\Events\PayoutFailed} fires once for each distinct failure (the payout, the
 * day and the reason), so a retried task that fails the same way raises it
 * once and this writes one note. The reason comes from the payout, where it
 * is stored with credentials masked, and is cut again here to hide account
 * numbers.
 *
 * @see \Siren\Notes\Engine\Service\Listeners\RegisterPayoutOutcomeNoteBlueprints
 * @implements CanHandle<\Siren\Fulfillments\Core\Events\PayoutFailed>
 */
class CreateNoteForPayoutFailed implements CanHandle
{
    public const KEY = 'payout_failed';

    public function __construct(protected PayoutOutcomeNoteWriter $writer)
    {
    }

    /**
     * @param \Siren\Fulfillments\Core\Events\PayoutFailed $event
     */
    public function handle(Event $event): void
    {
        // The event is read by its payout alone. The free plugin does not
        // ship automatic payouts, so this file never names the class.
        $payout = $event->getPayout();

        $this->writer->writeForPayout(self::KEY, $payout, [
            'failureReason' => PayoutNoteWords::failure($payout->getFailureReason()),
        ], $event->getActor());
    }
}
