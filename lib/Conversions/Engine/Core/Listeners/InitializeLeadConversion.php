<?php

namespace Siren\Conversions\Engine\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Commerce\Events\LeadInitialized;
use Siren\Commerce\Events\LeadTriggered;
use Siren\Conversions\Core\Events\ConversionInitialized;

/**
 * @implements CanHandle<LeadTriggered>
 */
class InitializeLeadConversion implements CanHandle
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
        $this->eventStrategy->broadcast(new LeadInitialized(
            $event->getOpportunityId(),
            $event->getSource(),
            $event->getBindingDataType(),
            $event->getBindingId()
        ));

        $this->eventStrategy->broadcast(new ConversionInitialized(
            $event->getOpportunityId(),
            [],
            'lead',
            $event->getBindingId(),
            $event->getBindingDataType(),
        ));
    }
}
