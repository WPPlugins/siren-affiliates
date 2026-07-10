<?php

namespace Siren\Engagements\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Programs\Core\Models\Program;

/**
 * Broadcast at the engagement-creation choke point ({@see \Siren\Engagements\Core\Services\EngagementTriggerService})
 * BEFORE an engagement is persisted, so any listener may veto it.
 *
 * This is a generic, tier-agnostic extensibility hook: Core knows nothing about *why* an
 * engagement might be suppressed — it just offers the seam. The Plus "customer filters" feature
 * is the only listener today; on builds without it the event is broadcast and ignored.
 *
 * The veto state lives on the event itself (a listener calls {@see suppress()} with a stable
 * reason key); the trigger service reads {@see isSuppressed()} / {@see getReason()} after the
 * broadcast returns. A mutable event like {@see \Siren\Utilities\Core\Events\StatusReportRequested},
 * but carrying a single veto flag + reason rather than an accumulated list.
 */
class EngagementCreationProposed implements Event
{
    private bool $suppressed = false;
    private ?string $reason = null;

    public function __construct(
        protected Program $program,
        protected Collaborator $collaborator,
        protected Opportunity $opportunity,
        protected string $engagementType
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

    /**
     * Veto this engagement's creation. $reason is a stable key (also a note-blueprint id) that
     * travels with the suppression so it can be logged and recorded in the activity feed.
     */
    public function suppress(string $reason): void
    {
        $this->suppressed = true;
        $this->reason = $reason;
    }

    public function isSuppressed(): bool
    {
        return $this->suppressed;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public static function getId(): string
    {
        return 'engagement_creation_proposed';
    }
}
