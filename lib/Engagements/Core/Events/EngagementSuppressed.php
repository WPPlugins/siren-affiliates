<?php

namespace Siren\Engagements\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Programs\Core\Models\Program;

/**
 * Broadcast after a proposed engagement was vetoed (see {@see EngagementCreationProposed}) — the
 * "didn't happen" sibling of {@see EngagementsTriggered}. Carries the tuple plus the suppression
 * reason key so downstream listeners can react (today: the Plus listener that records the
 * suppression as an activity-feed note).
 *
 * Broadcast by Core but only meaningful when something suppressed — i.e. when a Plus filter is
 * loaded. On Lite/Essentials nothing suppresses, so it never fires.
 */
class EngagementSuppressed implements Event
{
    public function __construct(
        protected Program $program,
        protected Collaborator $collaborator,
        protected Opportunity $opportunity,
        protected string $engagementType,
        protected ?string $reason
    ) {
    }

    public function getProgram(): Program
    {
        return $this->program;
    }

    public function getCollaborator(): Collaborator
    {
        return $this->collaborator;
    }

    public function getOpportunity(): Opportunity
    {
        return $this->opportunity;
    }

    public function getEngagementType(): string
    {
        return $this->engagementType;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public static function getId(): string
    {
        return 'engagement_suppressed';
    }
}
