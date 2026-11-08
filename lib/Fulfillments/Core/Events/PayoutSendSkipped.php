<?php

namespace Siren\Fulfillments\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fulfillments\Core\Models\PayoutActor;
use Siren\Fulfillments\Core\Enums\PayoutSkipReasons;
use Siren\Fulfillments\Core\Models\Payout;

/**
 * Siren did not try to send a payout, and left it as it was.
 *
 * It fires when a payout enters this state or its reason changes, not on
 * every attempt. A sweep that finds the same payout held back for the same
 * reason raises nothing.
 *
 * @see \Siren\Fulfillments\Core\Services\PayoutSkipRecorder Raises it.
 * @see PayoutSkipReasons
 */
final class PayoutSendSkipped implements Event
{
    /**
     * @param string $reason One of {@see PayoutSkipReasons}.
     */
    public function __construct(
        public readonly Payout $payout,
        public readonly string $reason,
        public readonly ?PayoutActor $actor = null
    ) {
    }

    public function getActor(): ?PayoutActor
    {
        return $this->actor;
    }

    public function getPayout(): Payout
    {
        return $this->payout;
    }

    public function getReason(): string
    {
        return $this->reason;
    }

    public static function getId(): string
    {
        return 'payout_send_skipped';
    }
}
