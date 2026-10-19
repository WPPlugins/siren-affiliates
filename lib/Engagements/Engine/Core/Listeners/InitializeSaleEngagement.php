<?php

namespace Siren\Engagements\Engine\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Engagements\Core\Events\EngagementInitialized;
use Siren\Engagements\Core\Events\TransactionTriggered;

/**
 * @implements CanHandle<TransactionTriggered>
 */
class InitializeSaleEngagement implements CanHandle
{
    protected EventStrategy $eventStrategy;

    public function __construct(EventStrategy $eventStrategy)
    {
        $this->eventStrategy = $eventStrategy;
    }

    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        $this->eventStrategy->broadcast(new EngagementInitialized($event->getOpportunityId(), $event->getTransactionDetails(), 'sale'));
    }
}