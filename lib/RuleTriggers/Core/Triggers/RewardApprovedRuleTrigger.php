<?php

namespace Siren\RuleTriggers\Core\Triggers;

use Siren\RuleTriggers\Core\Interfaces\RechecksRuleTriggerSettings;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Conversions\Core\Events\RewardApproved;
use Siren\RuleTriggers\Core\Enums\CoreRuleTriggerIds;
use Siren\RuleTriggers\Core\Interfaces\Provides\ProvidesCollaborator;
use Siren\RuleTriggers\Core\Interfaces\Provides\ProvidesPrograms;
use Siren\RuleTriggers\Core\Interfaces\Provides\ProvidesProperty;
use Siren\RuleTriggers\Core\Interfaces\RuleTrigger;
use Siren\RuleTriggers\Core\Models\RuleTriggerSubject;
use Siren\RuleTriggers\Core\Services\CoreRuleTriggerArgs;
use Siren\RuleTriggers\Core\Traits\WithArgDefinitions;
use Siren\RuleTriggers\Core\Traits\WithRuleTriggerDedupeKey;
use Siren\RuleTriggers\Core\Enums\RuleTriggerGroups;

/**
 * The {@see CoreRuleTriggerIds::REWARD_APPROVED} trigger. It stands for the notification
 * trigger of the same id, with the same name, group and events. Its
 * description says when it fires and names no consumer, and the notification
 * profile keeps its own words (RB1B-10).
 *
 * Settings ({@see CoreRuleTriggerArgs}): `programs`: any of the programs the approval names.
 *
 * Recheck ({@see RechecksRuleTriggerSettings}, RB1B-8): `programs` from the subject's `programIds`, which the event names, so nothing is read.
 */
final class RewardApprovedRuleTrigger implements RuleTrigger, RechecksRuleTriggerSettings, ProvidesCollaborator, ProvidesPrograms, ProvidesProperty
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
        return CoreRuleTriggerIds::REWARD_APPROVED;
    }

    public function getName(): string
    {
        return 'Reward approved';
    }

    public function getDescription(): string
    {
        return 'A collaborator\'s rewards are approved. Approving several of their rewards at once counts once.';
    }

    public function getGroup(): string
    {
        return RuleTriggerGroups::REWARDS;
    }

    public function getTriggeringEvents(): array
    {
        return [RewardApproved::class];
    }

    public function subjects(Event $event, array $args): array
    {
        if (!($event instanceof RewardApproved)) {
            return [];
        }

        if (!CoreRuleTriggerArgs::namesAny($args, CoreRuleTriggerArgs::PROGRAMS, $event->programIds)) {
            return [];
        }

        return [
            new RuleTriggerSubject(
                self::getId(),
                $args,
                collaboratorId: $event->collaboratorId,
                programIds: $event->programIds,
                propertyId: $event->propertyId,
                recordIds: $this->recordIdsOf([
                    RuleTriggerSubject::RECORD_OBLIGATION => $event->getObligationIds(),
                    RuleTriggerSubject::RECORD_CONVERSION => $event->getConversionIds(),
                ])
            ),
        ];
    }

    public function recheck(RuleTriggerSubject $subject, array $changed): bool
    {
        return CoreRuleTriggerArgs::namesAny($changed, CoreRuleTriggerArgs::PROGRAMS, $subject->programIds);
    }
}
