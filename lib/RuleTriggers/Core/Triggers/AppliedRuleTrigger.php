<?php

namespace Siren\RuleTriggers\Core\Triggers;

use Siren\RuleTriggers\Core\Interfaces\NamesCollaboratorMaybeAwaitingReview;
use Siren\RuleTriggers\Core\Interfaces\RechecksRuleTriggerSettings;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Events\CollaboratorApplied;
use Siren\RuleTriggers\Core\Enums\CoreRuleTriggerIds;
use Siren\RuleTriggers\Core\Interfaces\Provides\ProvidesCollaborator;
use Siren\RuleTriggers\Core\Interfaces\Provides\ProvidesDistributors;
use Siren\RuleTriggers\Core\Interfaces\Provides\ProvidesGroups;
use Siren\RuleTriggers\Core\Interfaces\Provides\ProvidesPrograms;
use Siren\RuleTriggers\Core\Interfaces\RuleTrigger;
use Siren\RuleTriggers\Core\Models\RuleTriggerSubject;
use Siren\RuleTriggers\Core\Services\CoreRuleTriggerArgs;
use Siren\RuleTriggers\Core\Traits\WithArgDefinitions;
use Siren\RuleTriggers\Core\Traits\WithRuleTriggerDedupeKey;
use Siren\RuleTriggers\Core\Enums\RuleTriggerGroups;

/**
 * The {@see CoreRuleTriggerIds::APPLIED} trigger. It stands for the notification
 * trigger of the same id, with the same name, group and events. Its
 * description says when it fires and names no consumer, and the notification
 * profile keeps its own words (RB1B-10).
 *
 * Settings ({@see CoreRuleTriggerArgs}): `programs`: any of the programs applied to.
 *
 * Recheck ({@see RechecksRuleTriggerSettings}, RB1B-8): `programs` from the subject's `programIds`, which the event names, so nothing is read.
 */
final class AppliedRuleTrigger implements RuleTrigger, NamesCollaboratorMaybeAwaitingReview, RechecksRuleTriggerSettings, ProvidesCollaborator, ProvidesPrograms, ProvidesDistributors, ProvidesGroups
{
    use WithArgDefinitions;
    use WithRuleTriggerDedupeKey;

    /**
     * @return list<\Siren\RuleTriggers\Core\Models\ArgDefinition>
     */
    public function getArgDefinitions(): array
    {
        return [CoreRuleTriggerArgs::programs()];
    }

    public static function getId(): string
    {
        return CoreRuleTriggerIds::APPLIED;
    }

    public function getName(): string
    {
        return 'Applied';
    }

    public function getDescription(): string
    {
        return 'Someone applies to join and confirms their email address. It happens once per application, before anyone approves or declines it.';
    }

    public function getGroup(): string
    {
        return RuleTriggerGroups::APPLICATIONS;
    }

    public function getTriggeringEvents(): array
    {
        return [CollaboratorApplied::class];
    }

    public function subjects(Event $event, array $args): array
    {
        if (!($event instanceof CollaboratorApplied)) {
            return [];
        }

        if (!CoreRuleTriggerArgs::namesAny($args, CoreRuleTriggerArgs::PROGRAMS, $event->programIds)) {
            return [];
        }

        return [
            new RuleTriggerSubject(
                self::getId(),
                $args,
                collaboratorId: $event->collaborator->getId(),
                programIds: $event->programIds,
                distributorIds: $event->distributorIds,
                groupIds: $event->groupIds,
                recordIds: [RuleTriggerSubject::RECORD_HAPPENING => [$event->happeningId]]
            ),
        ];
    }

    public function recheck(RuleTriggerSubject $subject, array $changed): bool
    {
        return CoreRuleTriggerArgs::namesAny($changed, CoreRuleTriggerArgs::PROGRAMS, $subject->programIds);
    }
}
