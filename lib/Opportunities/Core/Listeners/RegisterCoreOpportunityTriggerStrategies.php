<?php

namespace Siren\Opportunities\Core\Listeners;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Opportunities\Core\Events\OpportunityTriggerRegistryInitiated;
use Siren\Opportunities\Core\TriggerStrategies\SiteVisit;

/**
 * @implements CanHandle<OpportunityTriggerRegistryInitiated>
 */
class RegisterCoreOpportunityTriggerStrategies implements CanHandle
{
    protected EventStrategy $event;
    protected InstanceProvider $instanceProvider;

    public function __construct(EventStrategy $event, InstanceProvider $instanceProvider)
    {
        $this->instanceProvider = $instanceProvider;
        $this->event = $event;
    }

    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        $event->addStrategy(SiteVisit::class, fn() => new SiteVisit($this->instanceProvider));
    }
}