<?php

namespace Siren\Metrics\Core\Models;

use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Distributions\Core\Models\Distributor;

/**
 * Read-only context handed to {@see \Siren\Metrics\Core\Interfaces\MetricCalculationStrategy::calculate()}.
 *
 * Carries the trigger anchor (distributor, triggering collaborator) plus
 * the `distributorMetricTypeId` that a calc uses to load its own args
 * from `wp_siren_configs` (`type='distributorMetricTypeArg'`).
 */
final class MetricCalculationContext
{
    public function __construct(
        public readonly Distributor  $distributor,
        public readonly Collaborator $triggeringCollaborator,
        public readonly string       $metricType,
        public readonly int          $distributorMetricTypeId
    ) {}
}
