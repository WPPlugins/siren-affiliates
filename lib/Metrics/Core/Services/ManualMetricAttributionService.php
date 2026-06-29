<?php

namespace Siren\Metrics\Core\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Metrics\Core\Events\ManualMetricRequested;

/**
 * Service for manually attributing metrics to a collaborator.
 *
 * This service broadcasts a ManualMetricRequested event which triggers the Manual
 * metric strategy to create or update metrics for all active distributors with
 * 'manual' metric type configured for the collaborator.
 *
 * @see \Siren\Metrics\Core\Events\ManualMetricRequested
 * @see \Siren\Metrics\Core\TriggerStrategies\Manual
 */
class ManualMetricAttributionService
{
    protected EventStrategy $event;

    /**
     * @param EventStrategy $event The event broadcaster.
     */
    public function __construct(EventStrategy $event)
    {
        $this->event = $event;
    }

    /**
     * Attributes a metric to the specified collaborator.
     *
     * Broadcasts a ManualMetricRequested event which will be handled by the Manual
     * trigger strategy to create or update metrics for all active distributors
     * configured with the 'manual' metric type for this collaborator.
     *
     * @param Collaborator $collaborator The collaborator to attribute the metric to.
     * @return void
     */
    public function attributeMetric(Collaborator $collaborator): void
    {
        $this->event->broadcast(new ManualMetricRequested($collaborator));
    }
}
