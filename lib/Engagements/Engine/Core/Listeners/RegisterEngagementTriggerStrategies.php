<?php

namespace Siren\Engagements\Engine\Core\Listeners;

use Siren\Vendor\PHPNomad\Core\Events\Ready;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Programs\Core\Models\Program;
use Siren\Engagements\Core\Events\EngagementsTriggered;
use Siren\Engagements\Core\Interfaces\EngagementTriggerStrategy;
use Siren\Engagements\Core\Interfaces\EngagementTriggerStrategyProviderService;
use Siren\Engagements\Core\Interfaces\HasConfiguredTriggers;
use Siren\Opportunities\Core\Models\Opportunity;

/**
 * @implements CanHandle<Ready>
 */
class RegisterEngagementTriggerStrategies implements CanHandle
{
    protected EventStrategy $event;
    protected EngagementTriggerStrategyProviderService $registry;

    public function __construct(EventStrategy $event, EngagementTriggerStrategyProviderService $registry)
    {
        $this->registry = $registry;
        $this->event = $event;
    }

    /**
     * Registers event listeners for all available engagement trigger strategies.
     *
     * This method iterates through all registered engagement trigger strategies, retrieves each strategy instance, and attaches event listeners for the strategy's triggering events to handle engagement creation or updates.
     *
     * @param Event $event The event that triggered this handler (unused in current implementation).
     * @return void
     *
     * @see EngagementTriggerStrategyProviderService::getKeys()
     * @see attachEvents()
     */
    public function handle(Event $event): void
    {
        /** @var EngagementTriggerStrategy $activeTriggerType */
        foreach ($this->registry->getKeys() as $activeTriggerStrategyKey) {
            $strategy = $this->registry->get($activeTriggerStrategyKey);

            if ($strategy) {
                $this->attachEvents($strategy);
            }
        }
    }

    protected function handleTrigger(Event $event, EngagementTriggerStrategy $strategy): void
    {
        // Drop nulls: a strategy yields null when creation is skipped.
        $engagements = array_values(array_filter($strategy->maybeCreateOrUpdateEngagements($event)));

        if ($engagements) {
            // A strategy that stands for several configured triggers reports
            // the one this event fired, so reports count each on its own.
            $triggerId = $strategy instanceof HasConfiguredTriggers ? $strategy->configuredTriggerIdFor($event) : null;

            $this->event->broadcast(new EngagementsTriggered($engagements, $triggerId ?? $strategy::getId()));
        }
    }

    /**
     * @param EngagementTriggerStrategy $strategy
     * @return void
     */
    protected function attachEvents(EngagementTriggerStrategy $strategy)
    {
        foreach ($strategy->getTriggeringEvents() as $event) {
            $this->event->attach($event, fn(Event $event) => $this->handleTrigger($event, $strategy));
        }
    }
}

