<?php

namespace Siren\Metrics\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Models\Collaborator;

/**
 * Event broadcast when a manual metric attribution is requested for a collaborator.
 *
 * This event triggers the Manual metric strategy to create or update metrics
 * for all active distributors with 'manual' metric type configured for the collaborator.
 *
 * @see \Siren\Metrics\Core\TriggerStrategies\Manual
 * @see \Siren\Metrics\Core\Services\ManualMetricAttributionService
 */
class ManualMetricRequested implements Event
{
    public readonly Collaborator $collaborator;

    /**
     * @param Collaborator $collaborator The collaborator to attribute the metric to.
     */
    public function __construct(Collaborator $collaborator)
    {
        $this->collaborator = $collaborator;
    }

    /**
     * Gets the collaborator associated with this event.
     *
     * @return Collaborator
     */
    public function getCollaborator(): Collaborator
    {
        return $this->collaborator;
    }

    /**
     * Returns the unique event identifier for manual metric requested events.
     *
     * @return string The event ID 'manual_metric_requested'.
     */
    public static function getId(): string
    {
        return 'manual_metric_requested';
    }
}
