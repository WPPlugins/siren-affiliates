<?php

namespace Siren\Engagements\Core\Models;

use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Programs\Core\Models\Program;

/**
 * Read-only context handed to {@see \Siren\Engagements\Core\Interfaces\EngagementCalculation::calculate()}.
 *
 * Carries the trigger anchor (program, triggering collaborator, opportunity)
 * plus the `programEngagementTypeId` that a calc uses to load its own args
 * from `wp_siren_configs` (`type='programEngagementTypeArg'`).
 */
final class EngagementCalculationContext
{
    public function __construct(
        public readonly Program          $program,
        public readonly Collaborator     $triggeringCollaborator,
        public readonly Opportunity      $opportunity,
        public readonly string           $engagementType,
        public readonly int              $programEngagementTypeId
    ) {}
}
