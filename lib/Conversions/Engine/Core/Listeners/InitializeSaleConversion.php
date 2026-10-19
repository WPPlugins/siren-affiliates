<?php

namespace Siren\Conversions\Engine\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Commerce\Events\SaleInitialized;
use Siren\Commerce\Events\SaleTriggered;
use Siren\Conversions\Core\Events\ConversionInitialized;

/**
 * @implements CanHandle<SaleTriggered>
 */
class InitializeSaleConversion implements CanHandle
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
        $this->eventStrategy->broadcast(new SaleInitialized(
          $event->getOpportunityId(),
          $event->getTransactionDetails(),
          $event->getSource(),
          $event->getBindingDataType(),
          $event->getBindingId()
        ));

        $this->eventStrategy->broadcast(new ConversionInitialized(
            $event->getOpportunityId(),
            $event->getTransactionDetails(),
            'sale',
            $event->getBindingId(),
            $event->getBindingDataType(),
        ));
    }
}