<?php

namespace Siren\Engagements\Core\Services;

use Siren\Collaborators\Core\Services\CollaboratorAvailabilityService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Engagements\Core\Events\EngagementCreationProposed;
use Siren\Engagements\Core\Events\EngagementSuppressed;
use Siren\Engagements\Core\Interfaces\EngagementCalculationStrategyProviderService;
use Siren\Engagements\Core\Interfaces\TriggerTypeColumn;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Engagements\Core\Models\EngagementCalculationContext;
use Siren\Engagements\Core\Models\EngagementCalculationResult;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Programs\Core\Datastores\ProgramEngagementTypes\Interfaces\ProgramEngagementTypeDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\Core\Services\OccurredAtContext;

/**
 * Creates engagements for a (program, engagement type, opportunity)
 * tuple. The calculation strategy registered on the program × engagement-
 * type row decides who gets engagements and at what scores; the service
 * loops the calc results and persists one row each.
 */
class EngagementTriggerService
{
    protected DateFormatterService $dateFormatter;
    protected LoggerStrategy $logger;
    protected EngagementDatastore $engagements;
    protected ProgramEngagementTypeDatastore $programEngagementTypes;
    protected EngagementCalculationStrategyProviderService $calculations;
    protected CollaboratorDatastore $collaborators;
    protected EventStrategy $events;
    protected ?OccurredAtContext $occurredAt;

    public function __construct(
        ProgramEngagementTypeDatastore        $programEngagementTypes,
        EngagementDatastore                   $engagements,
        DateFormatterService                  $dateFormatter,
        LoggerStrategy                        $logger,
        EngagementCalculationStrategyProviderService  $calculations,
        CollaboratorDatastore                 $collaborators,
        EventStrategy                         $events,
        protected TriggerTypeColumn           $triggerTypeColumn,
        ?OccurredAtContext                    $occurredAt = null,
        protected ?EngagementNotTriggeredAnnouncer $notTriggered = null
    ) {
        $this->occurredAt = $occurredAt;
        $this->programEngagementTypes = $programEngagementTypes;
        $this->logger = $logger;
        $this->engagements = $engagements;
        $this->dateFormatter = $dateFormatter;
        $this->calculations = $calculations;
        $this->collaborators = $collaborators;
        $this->events = $events;
    }

    /**
     * Backward-compatible single-engagement entry point. Custom engagement
     * trigger strategies in third-party plugins still call this. Internally
     * delegates to {@see triggerEngagements()} and returns the first emitted
     * Engagement (or null) — which exactly matches the pre-refactor contract
     * for the only first-party calc that exists today (`fixed`, one result).
     *
     * Cascade calcs that produce multiple results will only surface their
     * first to callers that use this method; cascade-aware callers should
     * use `triggerEngagements()` directly.
     *
     * @deprecated since 1.3.0 — use {@see triggerEngagements()} which
     *             returns the full Engagement[] for calcs that produce
     *             more than one row. This wrapper exists so existing
     *             third-party trigger strategies don't fatal on upgrade
     *             and will be removed in a future major version.
     */
    public function triggerEngagement(
        string       $engagementType,
        Program      $program,
        Collaborator $triggeringCollaborator,
        Opportunity  $opportunity
    ): ?Engagement {
        $engagements = $this->triggerEngagements(
            $engagementType,
            $program,
            $triggeringCollaborator,
            $opportunity
        );

        return $engagements[0] ?? null;
    }

    /**
     * Resolves the program's calc strategy for this engagement type, runs
     * it, and creates one Engagement row per result. Returns the array of
     * Engagement records created or updated.
     *
     * @return Engagement[]
     */
    public function triggerEngagements(
        string       $engagementType,
        Program      $program,
        Collaborator $triggeringCollaborator,
        Opportunity  $opportunity
    ): array {
        if (!$this->canTrigger($program, $triggeringCollaborator, $opportunity)) {
            // The link or coupon matched, and a record it names is not
            // active. Say so on the activity notes, at most once a day.
            $this->notTriggered?->announce($engagementType, $program, $triggeringCollaborator, $opportunity);

            return [];
        }

        // Generic veto hook: broadcast before persisting so any listener may suppress this
        // engagement. Core knows nothing about why — the Plus "customer filters" feature is the
        // only listener today, and on builds without it the event is simply ignored.
        $proposal = new EngagementCreationProposed($program, $triggeringCollaborator, $opportunity, $engagementType);
        $this->events->broadcast($proposal);
        if ($proposal->isSuppressed()) {
            $this->logger->info('Engagement creation suppressed by a customer filter.', [
                'reason' => $proposal->getReason(),
                'programId' => $program->getId(),
                'collaboratorId' => $triggeringCollaborator->getId(),
                'opportunityId' => $opportunity->getId(),
                'engagementType' => $engagementType,
            ]);
            $this->events->broadcast(new EngagementSuppressed(
                $program,
                $triggeringCollaborator,
                $opportunity,
                $engagementType,
                $proposal->getReason()
            ));
            return [];
        }

        try {
            $peType = $this->programEngagementTypes->getEngagementTypeForProgram(
                $program->getId(),
                $engagementType
            );
        } catch (RecordNotFoundException $e) {
            // The program has no configuration for this engagement type — silent skip.
            return [];
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }

        $calc = $this->calculations->get($peType->getCalculationType());
        if ($calc === null) {
            // Config drift: the calc id stored on the row isn't registered.
            $this->logger->logException(new \RuntimeException(sprintf(
                "ProgramEngagementType %d references unregistered calculation '%s'.",
                $peType->getId(),
                $peType->getCalculationType()
            )));
            return [];
        }

        $context = new EngagementCalculationContext(
            $program,
            $triggeringCollaborator,
            $opportunity,
            $engagementType,
            $peType->getId()
        );

        $engagements = [];
        foreach ($calc->calculate($context) as $result) {
            /** @var EngagementCalculationResult $result */
            $engagement = $this->upsertEngagement($program, $opportunity, $result->collaboratorId, $result->score, $engagementType);
            if ($engagement !== null) {
                $engagements[] = $engagement;
            }
        }

        return $engagements;
    }

    /**
     * Validates the cross-domain status guard that used to live in
     * `canUpdateEngagement`: the program and the opportunity must be
     * active, and the (trigger) collaborator must be one who earns
     * ({@see CollaboratorAvailabilityService::earns()}), active or on their
     * way in. Cascade calcs that fan out to peer collaborators
     * are responsible for checking the peer's status themselves before
     * including them in the result list — the calc owns the
     * who-gets-credit decision.
     */
    protected function canTrigger(Program $program, Collaborator $collaborator, Opportunity $opportunity): bool
    {
        return $program->getStatus() === 'active'
            && CollaboratorAvailabilityService::earns($collaborator->getStatus())
            && $opportunity->getStatus() === 'active';
    }

    /**
     * Creates or updates the engagement row for the (program, opportunity,
     * collaborator) tuple. New rows take the result's score; existing
     * rows have the score ADDED to their current value (preserving the
     * pre-refactor accumulator semantics for repeated triggers on the
     * same opportunity).
     */
    private function upsertEngagement(Program $program, Opportunity $opportunity, int $collaboratorId, int $score, string $triggerType): ?Engagement
    {
        $existing = $this->getActiveEngagement($collaboratorId, $program->getId(), $opportunity->getId());

        try {
            if (!$existing) {
                $attributes = [
                    'collaboratorId' => $collaboratorId,
                    'programId' => $program->getId(),
                    'opportunityId' => $opportunity->getId(),
                    'status' => 'active',
                    'score' => $score,
                    // The raw trigger id, the engagement's type. Stays with the
                    // row: a repeat trigger adds score and keeps the first type.
                    'triggerType' => $triggerType,
                ];

                // A forwarded event dates the engagement when it happened.
                $occurredAt = $this->occurredAt?->get();
                if ($occurredAt !== null) {
                    $attributes['dateCreated'] = $this->dateFormatter->getDateStringOrNull($this->occurredAt->now());
                }

                // A table without the column would refuse the write, and that
                // must not cost anyone a reward.
                if (!$this->triggerTypeColumn->isPresent()) {
                    unset($attributes['triggerType']);
                }

                /** @var Engagement $created */
                $created = $this->engagements->create($attributes);
                return $created;
            }

            $this->engagements->update($existing->getId(), [
                'score' => $existing->getScore() + $score,
                'dateModified' => $this->dateFormatter->getDateStringOrNull(new \DateTime()),
            ]);

            /** @var Engagement $updated */
            $updated = $this->engagements->find($existing->getId());
            return $updated;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return null;
        }
    }

    private function getActiveEngagement(int $collaboratorId, int $programId, int $opportunityId): ?Engagement
    {
        try {
            return $this->engagements->getActiveEngagement($collaboratorId, $programId, $opportunityId);
        } catch (RecordNotFoundException $e) {
            return null;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return null;
        }
    }
}
