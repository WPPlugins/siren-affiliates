<?php

namespace Siren\Metrics\Core\Models;

/**
 * One metric row to emit. The trigger service creates a Metric record per
 * result from a calculation — same distributor + same period's
 * distribution, one record per (collaboratorId, score) tuple.
 */
final class MetricCalculationResult
{
    public function __construct(
        public readonly int $collaboratorId,
        public readonly int $score
    ) {}
}
