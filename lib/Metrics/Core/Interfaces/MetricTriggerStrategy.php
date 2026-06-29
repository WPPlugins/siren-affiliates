<?php

namespace Siren\Metrics\Core\Interfaces;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Metrics\Core\Models\Metric;

interface MetricTriggerStrategy
{
    /**
     * @return string The name of this strategy.
     */
    public function getName(): string;

    /**
     * @return string A description of the strategy.
     */
    public function getDescription(): string;

    /**
     * @return class-string<Event>[] A list of events that this trigger should fire against.
     */
    public function getTriggeringEvents(): array;

    /**
     * Attempts to create metrics in the context of the specified event.
     *
     * @param Event $event
     * @return Metric[]
     */
    public function maybeCreateOrUpdateMetrics(Event $event): array;

    /**
     * Returns the unique identifier for this strategy used for registration and lookup.
     *
     * @return string
     */
    public static function getId(): string;
}