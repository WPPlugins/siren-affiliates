<?php

namespace Siren\Metrics\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

class MetricsTriggered implements Event
{
    protected string $id;
    protected array $metrics;

    public function __construct(array $metrics, string $strategyId)
    {
        $this->strategyId = $strategyId;
        $this->metrics = $metrics;
    }

    public function getMetrics(): array
    {
        return $this->metrics;
    }

    public function getStrategyId(): string
    {
        return $this->strategyId;
    }

    /**
     * Retrieves the unique event identifier for metrics triggered events.
     *
     * @return string The event ID 'metrics_triggered'.
     */
    public static function getId(): string
    {
        return 'metrics_triggered';
    }
}