<?php

namespace Siren\Collaborators\Core\RuleTriggers;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Events\CollaboratorLeft;
use Siren\RuleTriggers\Core\Interfaces\Provides\ProvidesCollaborator;
use Siren\RuleTriggers\Core\Interfaces\Provides\ProvidesDistributors;
use Siren\RuleTriggers\Core\Interfaces\Provides\ProvidesGroups;
use Siren\RuleTriggers\Core\Interfaces\Provides\ProvidesPrograms;
use Siren\RuleTriggers\Core\Interfaces\RechecksRuleTriggerSettings;
use Siren\RuleTriggers\Core\Interfaces\RuleTrigger;
use Siren\RuleTriggers\Core\Models\RuleTriggerSubject;
use Siren\RuleTriggers\Core\Services\CoreRuleTriggerArgs;
use Siren\RuleTriggers\Core\Traits\WithArgDefinitions;

/**
 * The "Left" rule trigger, on {@see CollaboratorLeft}.
 *
 * The Collaborators module raises the event and registers this trigger
 * ({@see \Siren\Collaborators\Service\Listeners\RegisterCollaboratorRuleTriggers}),
 * so every build with the shared registry has it, with or without enrollers.
 *
 * One subject per event: the collaborator and the places they are really out
 * of, as the event lists them, with the event's cause mapped by
 * {@see MembershipRuleTriggerCause}. It reads nothing but the event, so a
 * membership that runs out, which leaves through the same path, fires it like
 * any other leave.
 *
 * It defines its own key: the sha1 of the event's `dedupeKey`. The event's
 * key already tells every leave apart and survives a replay of the same
 * event, and hashing it keeps it inside the 64 characters a consumer's claim
 * column holds, where the raw key grows by a token for each place.
 *
 * Settings, the core ones ({@see CoreRuleTriggerArgs}): `programs` and
 * `distributors`, any of the programs, and any of the distributors, left,
 * applied in {@see subjects()} as joined applies them. A missing or null
 * setting narrows nothing. A leave that names none of a setting's kind,
 * such as leaving only a group, doesn't match it. Collaborator groups ship
 * from Plus, so their `groups` setting comes from the groups module
 * ({@see \Siren\Plus\Core\Groups\RuleTriggers\LeftGroupsArgExtension}),
 * as "Added to a group" takes it, and a build without groups has none.
 *
 * Recheck ({@see RechecksRuleTriggerSettings}): both from the subject's
 * `programIds` and `distributorIds`, which the event names, so nothing is
 * read.
 */
final class LeftRuleTrigger implements RuleTrigger, RechecksRuleTriggerSettings, ProvidesCollaborator, ProvidesPrograms, ProvidesDistributors, ProvidesGroups
{
    use WithArgDefinitions;

    /**
     * @return list<\Siren\RuleTriggers\Core\Models\ArgDefinition>
     */
    public function getArgDefinitions(): array
    {
        return [CoreRuleTriggerArgs::programs(), CoreRuleTriggerArgs::distributors()];
    }

    public static function getId(): string
    {
        return 'left';
    }

    public function getName(): string
    {
        return 'Left';
    }

    public function getDescription(): string
    {
        return 'A collaborator is taken out of programs, distributors or collaborator groups. A program or distributor they still have through a collaborator group doesn\'t count, and deleting a collaborator, a program, a distributor or a group isn\'t leaving.';
    }

    public function getGroup(): string
    {
        return 'Membership';
    }

    public function getTriggeringEvents(): array
    {
        return [CollaboratorLeft::class];
    }

    public function subjects(Event $event, array $args): array
    {
        if (!($event instanceof CollaboratorLeft)) {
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
                collaboratorId: $event->collaboratorId,
                programIds: $event->programIds,
                distributorIds: $event->distributorIds,
                groupIds: $event->groupIds,
                cause: MembershipRuleTriggerCause::of($event->cause)
            ),
        ];
    }

    public function recheck(RuleTriggerSubject $subject, array $changed): bool
    {
        return CoreRuleTriggerArgs::namesAny($changed, CoreRuleTriggerArgs::PROGRAMS, $subject->programIds)
            && CoreRuleTriggerArgs::namesAny($changed, CoreRuleTriggerArgs::DISTRIBUTORS, $subject->distributorIds);
    }

    /**
     * The sha1 of the event's own key.
     *
     * @throws \InvalidArgumentException For an event this trigger does not list, which gives no subject, so no key is made from nothing.
     */
    public function getDedupeKey(Event $event, RuleTriggerSubject $subject, array $args): string
    {
        if (!($event instanceof CollaboratorLeft)) {
            throw new \InvalidArgumentException('The "left" trigger keys only a collaborator leaving.');
        }

        return sha1($event->dedupeKey);
    }
}
