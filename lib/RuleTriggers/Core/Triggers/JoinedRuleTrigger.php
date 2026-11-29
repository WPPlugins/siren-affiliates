<?php

namespace Siren\RuleTriggers\Core\Triggers;

use Siren\RuleTriggers\Core\Interfaces\RechecksRuleTriggerSettings;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Events\CollaboratorJoined;
use Siren\Collaborators\Core\Events\CollaboratorJoinedWhileNotActive;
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
 * The {@see CoreRuleTriggerIds::JOINED} trigger. It stands for the notification
 * trigger of the same id, with the same name, group and events. Its
 * description says when it fires and names no consumer, and the notification
 * profile keeps its own words (RB1B-10).
 *
 * Settings ({@see CoreRuleTriggerArgs}): `programs` and `distributors`: any of the programs, and any of the distributors, joined.
 *
 * Its event is an active collaborator's join ({@see CollaboratorJoined}),
 * which every consumer hears. Anyone else's join, of any status but the
 * Trash ({@see CollaboratorJoinedWhileNotActive}), reaches enrollers alone
 * (AE93): {@see \Siren\Plus\Service\Enrollers\Listeners\EnrollOnJoinWhileNotActive}
 * hands it to the enroller engine under this trigger, and
 * {@see subjects()} reads it as it reads the other. The email and the
 * notice of a join stay for active collaborators.
 *
 * Recheck ({@see RechecksRuleTriggerSettings}, RB1B-8): `programs` and `distributors` from the subject's `programIds` and `distributorIds`, which the event names, so nothing is read.
 */
final class JoinedRuleTrigger implements RuleTrigger, RechecksRuleTriggerSettings, ProvidesCollaborator, ProvidesPrograms, ProvidesDistributors, ProvidesGroups
{
    use WithArgDefinitions;
    use WithRuleTriggerDedupeKey;

    /**
     * @return list<\Siren\RuleTriggers\Core\Models\ArgDefinition>
     */
    public function getArgDefinitions(): array
    {
        return [CoreRuleTriggerArgs::programs(), CoreRuleTriggerArgs::distributors()];
    }

    public static function getId(): string
    {
        return CoreRuleTriggerIds::JOINED;
    }

    public function getName(): string
    {
        return 'Joined';
    }

    public function getDescription(): string
    {
        return 'An active collaborator is added to more programs, distributors or collaborator groups, such as when an admin approves their request to join more.';
    }

    /**
     * Membership ({@see \Siren\RuleTriggers\Core\Enums\RuleTriggerGroups::MEMBERSHIP}),
     * since joining more programs or groups is a change to a collaborator's
     * place, not an application (RB3-B1, RuleTriggerGroupsTest).
     */
    public function getGroup(): string
    {
        return RuleTriggerGroups::MEMBERSHIP;
    }

    public function getTriggeringEvents(): array
    {
        return [CollaboratorJoined::class];
    }

    public function subjects(Event $event, array $args): array
    {
        if (!($event instanceof CollaboratorJoined) && !($event instanceof CollaboratorJoinedWhileNotActive)) {
            return [];
        }

        if (
            !CoreRuleTriggerArgs::namesAny($args, CoreRuleTriggerArgs::PROGRAMS, $event->programIds)
            || !CoreRuleTriggerArgs::namesAny($args, CoreRuleTriggerArgs::DISTRIBUTORS, $event->distributorIds)
        ) {
            return [];
        }

        return [
            new RuleTriggerSubject(
                self::getId(),
                $args,
                collaboratorId: $event->getCollaboratorId(),
                programIds: $event->programIds,
                distributorIds: $event->distributorIds,
                groupIds: $event->groupIds,
                recordIds: [RuleTriggerSubject::RECORD_HAPPENING => [$event->happeningId]]
            ),
        ];
    }

    public function recheck(RuleTriggerSubject $subject, array $changed): bool
    {
        return CoreRuleTriggerArgs::namesAny($changed, CoreRuleTriggerArgs::PROGRAMS, $subject->programIds)
            && CoreRuleTriggerArgs::namesAny($changed, CoreRuleTriggerArgs::DISTRIBUTORS, $subject->distributorIds);
    }
}
