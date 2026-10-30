<?php

namespace Siren\Inbound\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Events\TransactionCompleted;
use Siren\Inbound\Service\Services\PendingRefundService;

/**
 * Replays the refunds that arrived before their order, once the sale is complete.
 *
 * It listens for the completed sale rather than the recorded one, because a
 * refund reverses the sale's commission, and the commission exists only once
 * the sale's conversions and rewards are issued. Every path that records an
 * inbound order announces the sale complete after that: a live delivery, a
 * delivery replayed after a pause, an order a claim or the held order sweep
 * records, and a renewal. Auto-approve runs on the same announcement, and the
 * engine's listeners are attached before this one, so a whole refund reverses
 * a commission auto-approve has already approved, as a live refund would.
 *
 * @see PendingRefundService
 * @implements CanHandle<TransactionCompleted>
 */
class ReplayPendingRefunds implements CanHandle
{
    public function __construct(protected PendingRefundService $refunds)
    {
    }

    /**
     * @param TransactionCompleted $event
     */
    public function handle(Event $event): void
    {
        $this->refunds->replayFor($event->getTransaction()->getId());
    }
}
