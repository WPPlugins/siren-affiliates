<?php

namespace Siren\Opportunities\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Opportunities\Core\Events\OpportunityLocatorRegistryInitiated;
use Siren\Opportunities\Core\Locators\OpportunityFromCookie;
use Siren\Opportunities\Core\Locators\OpportunityFromHeader;
use Siren\Opportunities\Core\Locators\OpportunityFromMappingTable;

/**
 * @implements CanHandle<OpportunityLocatorRegistryInitiated>
 */
class RegisterCoreOpportunityLocators implements CanHandle
{
    protected EventStrategy $event;

    public function __construct(EventStrategy $event)
    {
        $this->event = $event;
    }

    public function handle(Event $event): void
    {
        $event->addLocator(OpportunityFromHeader::class);
        $event->addLocator(OpportunityFromCookie::class);
        $event->addLocator(OpportunityFromMappingTable::class);
    }
}