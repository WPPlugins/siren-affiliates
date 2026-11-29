<?php

namespace Siren\Engagements\Core\Services;

use Siren\Collaborators\Core\Services\CollaboratorAvailabilityService;
use DateTimeImmutable;
use DateTimeZone;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Engagements\Core\Events\EngagementNotTriggered;
use Siren\Notes\Core\Services\HistoricalWriteScope;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Programs\Core\Models\Program;
use Siren\Utilities\Core\Interfaces\MomentLedger;
use Throwable;

/**
 * Announces that an engagement was not credited because the program, the
 * collaborator or the opportunity is not active, and keeps the announcement
 * rare.
 *
 * A collaborator's link is followed by every visitor, so a deactivated
 * collaborator or a paused program meets this on each visit. The moment
 * ledger remembers one moment for each program, collaborator and reason for
 * each day (`engagement-not-triggered:{collaborator}:{program}:{reason}:{day}`),
 * so a busy link raises one event a day and not one for every visit. A
 * collaborator who is not active is the same in every program, so that reason
 * keeps one moment for the collaborator and their status each day
 * (`engagement-not-triggered:collaborator:{collaborator}:{status}:{day}`).
 * While a historical write is under way nothing is announced and no moment is
 * used up. An
 * opportunity that is not active keeps its own moment for each collaborator
 * and program, since it belongs to one visitor
 * (`engagement-not-triggered:opportunity:{opportunity}:{collaborator}:{program}`).
 *
 * Announcing never changes whether an engagement is credited, and a fault in
 * it is logged and goes no further.
 */
class EngagementNotTriggeredAnnouncer
{
    public function __construct(
        protected MomentLedger $moments,
        protected EventStrategy $events,
        protected LoggerStrategy $logger,
        protected ?HistoricalWriteScope $historical = null
    ) {
    }

    /**
     * Announces the first record found not to be active, when this reason
     * is new for the day.
     */
    public function announce(string $engagementType, Program $program, Collaborator $collaborator, Opportunity $opportunity): void
    {
        try {
            if ($this->historical?->isActive()) {
                return;
            }

            if ($program->getStatus() !== 'active') {
                $reason = EngagementNotTriggered::PROGRAM_INACTIVE;
                $status = $program->getStatus();
            } elseif (!CollaboratorAvailabilityService::earns($collaborator->getStatus())) {
                $reason = EngagementNotTriggered::COLLABORATOR_INACTIVE;
                $status = $collaborator->getStatus() ?? 'unknown';
            } elseif ($opportunity->getStatus() !== 'active') {
                $reason = EngagementNotTriggered::OPPORTUNITY_INACTIVE;
                $status = $opportunity->getStatus();
            } else {
                return;
            }

            $key = match ($reason) {
                EngagementNotTriggered::OPPORTUNITY_INACTIVE => sprintf('engagement-not-triggered:opportunity:%d:%d:%d', $opportunity->getId(), $collaborator->getId(), $program->getId()),
                EngagementNotTriggered::COLLABORATOR_INACTIVE => sprintf('engagement-not-triggered:collaborator:%d:%s:%s', $collaborator->getId(), $status, $this->today()),
                default => sprintf('engagement-not-triggered:%d:%d:%s:%s', $collaborator->getId(), $program->getId(), $reason, $this->today()),
            };

            if (!$this->moments->first($key)) {
                return;
            }

            $this->events->broadcast(new EngagementNotTriggered($program, $collaborator, $opportunity, $engagementType, $reason, $status));
        } catch (Throwable $e) {
            $this->logger->error('Could not announce an engagement that was not credited: ' . $e->getMessage(), ['exception' => $e]);
        }
    }

    /**
     * The current day in UTC, so the day does not move with the viewer.
     */
    protected function today(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d');
    }
}
