<?php

namespace Siren\Metrics\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Metrics\Core\Events\MetricsTriggered;
use Siren\Metrics\Core\Interfaces\MetricTriggerStrategy;
use Siren\Metrics\Core\Interfaces\MetricTypeStorageService;

class RegisterMetricTriggerStrategies
{
    protected EventStrategy $event;
    protected MetricTypeStorageService $registry;

    public function __construct(EventStrategy $event, MetricTypeStorageService $registry)
    {
        $this->registry = $registry;
        $this->event = $event;
    }

    public function handle(Event $event): void
    {
        /** @var MetricTriggerStrategy $activeTriggerType */
        foreach ($this->registry->getKeys() as $activeTriggerStrategyKey) {
            $strategy = $this->registry->get($activeTriggerStrategyKey);

            if ($strategy) {
                $this->attachEvents($strategy);
            }
        }
    }

    protected function handleTrigger(Event $event, MetricTriggerStrategy $strategy): void
    {
        // Drop nulls: a strategy yields null when creation is skipped.
        $metrics = array_values(array_filter($strategy->maybeCreateOrUpdateMetrics($event)));

        if ($metrics) {
            $this->event->broadcast(new MetricsTriggered($metrics, $strategy::getId()));
        }
    }

    /**
     * @param MetricTriggerStrategy $strategy
     * @return void
     */
    protected function attachEvents(MetricTriggerStrategy $strategy)
    {
        foreach ($strategy->getTriggeringEvents() as $event) {
            $this->event->attach($event, fn(Event $event) => $this->handleTrigger($event, $strategy));
        }
    }
}

