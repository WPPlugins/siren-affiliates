<?php

namespace Siren\Engagements\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Programs\Core\Models\Program;

/**
 * A collaborator's link or coupon matched a visitor and a program, and Siren
 * did not credit the collaborator because the program, the collaborator or
 * the opportunity is not active.
 *
 * It fires at most once a day for a program and collaborator, and once for an
 * opportunity that is not active, since a link can be followed again and
 * again.
 *
 * @see \Siren\Engagements\Core\Services\EngagementNotTriggeredAnnouncer Raises it.
 */
final class EngagementNotTriggered implements Event
{
    public const PROGRAM_INACTIVE = 'program_inactive';
    public const COLLABORATOR_INACTIVE = 'collaborator_inactive';
    public const OPPORTUNITY_INACTIVE = 'opportunity_inactive';

    /**
     * @param string $reason One of the reason constants of this event.
     * @param string $status The status of the record the reason names.
     */
    public function __construct(
        public readonly Program $program,
        public readonly Collaborator $collaborator,
        public readonly Opportunity $opportunity,
        public readonly string $engagementType,
        public readonly string $reason,
        public readonly string $status
    ) {
    }

    public static function getId(): string
    {
        return 'engagement_not_triggered';
    }
}
