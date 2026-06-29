<?php

namespace Siren\Metrics\Core\Interfaces;

use Siren\Core\Core\Interfaces\HasRequiredArgs;
use Siren\Metrics\Core\Models\MetricCalculationContext;
use Siren\Metrics\Core\Models\MetricCalculationResult;

/**
 * Pluggable scoring strategy for a metric trigger.
 *
 * Mirror of {@see \Siren\Engagements\Core\Interfaces\EngagementCalculationStrategy}
 * for the distributor/metric side. When a metric trigger fires, the
 * calculation strategy chosen on a distributor × metric-type row decides
 * who gets metric credits and how much each gets. The default `Fixed`
 * strategy wraps the historical static-value behavior.
 *
 * Strategies live in the standard 3-tier registry: Plus, Pro, and third
 * parties contribute their own via
 * {@see \Siren\Metrics\Core\Events\MetricCalculationRegistryInitiated}.
 */
interface MetricCalculationStrategy extends HasRequiredArgs
{
    /**
     * Stable identifier for the strategy, stored in
     * `wp_siren_distributor_metric_types.calculationType` and used as
     * the registry key. Lowercase camelCase — e.g. `'fixed'`,
     * `'groupMembership'`.
     */
    public static function getId(): string;

    public function getName(): string;

    public function getDescription(): string;

    /**
     * Produces the metrics to emit for one distributor × triggering
     * collaborator. The caller (the trigger service) loops the result and
     * creates one Metric record per entry.
     *
     * Args are loaded from `wp_siren_configs` (keyed by
     * `distributorMetricTypeArg` / context's `distributorMetricTypeId`)
     * and read inside the strategy.
     *
     * @return MetricCalculationResult[]
     */
    public function calculate(MetricCalculationContext $context): array;
}
