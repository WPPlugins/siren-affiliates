<?php

namespace Siren\Engagements\Core\Models;

/**
 * One engagement row to emit. The trigger service creates an Engagement
 * record per result from a calculation — same program + same opportunity,
 * one record per (collaboratorId, score) tuple.
 */
final class EngagementCalculationResult
{
    public function __construct(
        public readonly int $collaboratorId,
        public readonly int $score
    ) {}
}
