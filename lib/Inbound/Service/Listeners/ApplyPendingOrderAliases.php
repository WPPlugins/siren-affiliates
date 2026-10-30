<?php

namespace Siren\Inbound\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Inbound\Service\Services\PendingOrderAliasService;
use Siren\Transactions\Core\Events\TransactionLinesRecorded;

/**
 * Applies the aliases that arrived before their order, once the order is recorded.
 *
 * It listens for the recorded sale rather than in a source, so every path
 * that records an inbound order applies them: a live delivery, a delivery
 * replayed after a pause, and an order a claim or the held order sweep
 * records. A sale with no order id has nothing to apply.
 *
 * @see PendingOrderAliasService
 * @implements CanHandle<TransactionLinesRecorded>
 */
class ApplyPendingOrderAliases implements CanHandle
{
    public function __construct(protected PendingOrderAliasService $aliases)
    {
    }

    /**
     * @param TransactionLinesRecorded $event
     */
    public function handle(Event $event): void
    {
        $orderId = $event->getBindingId();
        $orderType = $event->getBindingDataType();

        if ($orderId === null || $orderId === '' || $orderType === null || $orderType === '') {
            return;
        }

        $this->aliases->applyTo($event->getTransaction()->getId(), (string) $orderId, $orderType);
    }
}
