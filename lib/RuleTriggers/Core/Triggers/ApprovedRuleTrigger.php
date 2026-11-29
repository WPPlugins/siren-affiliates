<?php

namespace Siren\RuleTriggers\Core\Triggers;

use Siren\RuleTriggers\Core\Interfaces\RechecksRuleTriggerSettings;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Events\CollaboratorAccountReady;
use Siren\RuleTriggers\Core\Enums\CoreRuleTriggerIds;
use Siren\RuleTriggers\Core\Interfaces\Provides\ProvidesCollaborator;
use Siren\RuleTriggers\Core\Interfaces\RuleTrigger;
use Siren\RuleTriggers\Core\Models\RuleTriggerSubject;
use Siren\RuleTriggers\Core\Services\CoreRuleTriggerArgs;
use Siren\RuleTriggers\Core\Traits\WithArgDefinitions;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerFacts;
use Siren\RuleTriggers\Core\Traits\WithRuleTriggerDedupeKey;
use Siren\RuleTriggers\Core\Enums\RuleTriggerGroups;

/**
 * The {@see CoreRuleTriggerIds::APPROVED} trigger. It stands for the notification
 * trigger of the same id, with the same name, group and events. Its
 * description says when it fires and names no consumer, and the notification
 * profile keeps its own words (RB1B-10).
 *
 * Settings ({@see CoreRuleTriggerArgs}): `programs`: any program the approval gave when the event names them ({@see CollaboratorAccountReady::$programIds}, RB2-6), else any program the collaborator is in when approved, read through {@see RuleTriggerFacts::programIdsOfCollaborator()}.
 *
 * It reads facts only for a rule that has a setting needing one. Built
 * without a facts reader (by hand, in a test), such a setting throws
 * {@see \LogicException}, so a missing reader never passes or drops a
 * happening silently. The container always supplies one.
 *
 * Recheck ({@see RechecksRuleTriggerSettings}, RB1B-8): `programs` reads the subject's `programIds`, the programs the approval gave, when the subject carries any. A subject with none answers null, since the collaborator's memberships now are a different fact from the ones at approval, so a changed `programs` stops a delayed send (N923).
 */
final class ApprovedRuleTrigger implements RuleTrigger, RechecksRuleTriggerSettings, ProvidesCollaborator
{
    use WithArgDefinitions;
    use WithRuleTriggerDedupeKey;

    public function __construct(protected ?RuleTriggerFacts $facts = null)
    {
    }

    /**
     * @return list<\Siren\RuleTriggers\Core\Models\ArgDefinition>
     */
    public function getArgDefinitions(): array
    {
        return [CoreRuleTriggerArgs::programs()];
    }

    public static function getId(): string
    {
        return CoreRuleTriggerIds::APPROVED;
    }

    public function getName(): string
    {
        return 'Approved';
    }

    public function getDescription(): string
    {
        return 'An applicant becomes an active collaborator, whether an admin approved them or their application was approved on its own.';
    }

    public function getGroup(): string
    {
        return RuleTriggerGroups::APPLICATIONS;
    }

    public function getTriggeringEvents(): array
    {
        return [CollaboratorAccountReady::class];
    }

    public function subjects(Event $event, array $args): array
    {
        if (!($event instanceof CollaboratorAccountReady)) {
            return [];
        }

        $programs = $args[CoreRuleTriggerArgs::PROGRAMS] ?? null;
        $given = $event->programIds;

        if ($programs !== null && !CoreRuleTriggerArgs::namesAny($args, CoreRuleTriggerArgs::PROGRAMS, $given ?? $this->requireFacts()->programIdsOfCollaborator($event->getCollaborator()->getId()))) {
            return [];
        }

        return [
            new RuleTriggerSubject(
                self::getId(),
                $args,
                collaboratorId: $event->getCollaborator()->getId(),
                programIds: $given ?? [],
                recordIds: [RuleTriggerSubject::RECORD_HAPPENING => [$event->happeningId]]
            ),
        ];
    }

    public function recheck(RuleTriggerSubject $subject, array $changed): ?bool
    {
        // A subject with no programs can't be judged: the collaborator's
        // memberships now are a different fact from the ones at approval.
        if ($subject->programIds === []) {
            return null;
        }

        return CoreRuleTriggerArgs::namesAny($changed, CoreRuleTriggerArgs::PROGRAMS, $subject->programIds);
    }

    private function requireFacts(): RuleTriggerFacts
    {
        return $this->facts ?? throw new \LogicException('The approved rule trigger needs a facts reader to apply its programs setting.');
    }
}
