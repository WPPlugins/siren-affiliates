<?php

namespace Siren\Opportunities\Core\Listeners;

use Siren\Vendor\PHPNomad\Core\Events\Ready;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Opportunities\Core\Events\OpportunityTriggered;
use Siren\Opportunities\Core\Interfaces\OpportunityStrategyLocatorService;
use Siren\Opportunities\Core\Interfaces\OpportunityTriggerStrategy;

/**
 * @implements CanHandle<Ready>
 */
class RegisterOpportunityTriggerStrategies implements CanHandle
{
    protected EventStrategy $event;
    protected OpportunityStrategyLocatorService $registry;

    public function __construct(EventStrategy $event, OpportunityStrategyLocatorService $registry)
    {
        $this->event = $event;
        $this->registry = $registry;
    }

    public function handle(Event $event): void
    {
        /** @var OpportunityTriggerStrategy $activeTriggerType */
        foreach($this->registry->getActive() as $activeTriggerStrategy){
            $this->attachEvents($activeTriggerStrategy);
        }
    }

    protected function handleTrigger(Event $event, OpportunityTriggerStrategy $strategy): void
    {
        if($opportunity = $strategy->maybeCreateOrUpdateOpportunity($event)){
            $this->event->broadcast(new OpportunityTriggered($opportunity, $strategy->getId()));
        }
    }

    /**
     * @param OpportunityTriggerStrategy $strategy
     * @return void
     */
    protected function attachEvents(OpportunityTriggerStrategy $strategy)
    {
        foreach($strategy->getTriggeringEvents() as $event){
            $this->event->attach($event, fn(Event $event) => $this->handleTrigger($event, $strategy));
        }
    }
}