<?php

namespace Siren\WordPress\Integration\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Notes that an automatic payout failed, so the admin screens show
 * {@see ShowFailedPayoutsNotice} until no failed payout is left.
 *
 * It stores only that a payout failed and when. The notice counts the
 * failed payouts itself, so a payout retried or paid another way drops out
 * of it on its own.
 *
 * @implements CanHandle<\Siren\Fulfillments\Core\Events\PayoutFailed>
 */
class RememberFailedPayouts implements CanHandle
{
    /** The option that holds when the last automatic payout failed. */
    public const OPTION = 'siren_payout_failed_at';

    public function handle(Event $event): void
    {
        update_option(self::OPTION, time(), false);
    }
}
