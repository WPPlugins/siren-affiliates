<?php

namespace Siren\Opportunities\Core\Listeners;

use Siren\Vendor\PHPNomad\Core\Events\Ready;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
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
    protected LoggerStrategy $logger;

    public function __construct(EventStrategy $event, OpportunityStrategyLocatorService $registry, LoggerStrategy $logger)
    {
        $this->event = $event;
        $this->registry = $registry;
        $this->logger = $logger;
    }

    public function handle(Event $event): void
    {
        /** @var OpportunityTriggerStrategy $activeTriggerType */
        foreach($this->registry->getActive() as $activeTriggerStrategy){
            $this->attachEvents($activeTriggerStrategy);
        }
    }

    /**
     * Runs one trigger. The triggering events include every page view, so a
     * datastore that fails here is logged, and the page still renders.
     */
    protected function handleTrigger(Event $event, OpportunityTriggerStrategy $strategy): void
    {
        try {
            $opportunity = $strategy->maybeCreateOrUpdateOpportunity($event);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e, 'An opportunity trigger could not record the visit.', ['trigger' => $strategy->getId()], 'error');

            return;
        }

        if ($opportunity) {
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
