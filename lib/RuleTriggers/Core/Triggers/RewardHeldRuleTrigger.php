<?php

namespace Siren\RuleTriggers\Core\Triggers;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Obligations\Core\Events\RewardHeldForReview;
use Siren\RuleTriggers\Core\Enums\CoreRuleTriggerIds;
use Siren\RuleTriggers\Core\Interfaces\Provides\ProvidesCollaborator;
use Siren\RuleTriggers\Core\Interfaces\Provides\ProvidesProperty;
use Siren\RuleTriggers\Core\Interfaces\RuleTrigger;
use Siren\RuleTriggers\Core\Models\RuleTriggerSubject;
use Siren\RuleTriggers\Core\Traits\WithNoArgDefinitions;
use Siren\RuleTriggers\Core\Traits\WithRuleTriggerDedupeKey;
use Siren\RuleTriggers\Core\Enums\RuleTriggerGroups;

/**
 * The {@see CoreRuleTriggerIds::REWARD_HELD} trigger. It stands for the notification
 * trigger of the same id, with the same name, group and events. Its
 * description says when it fires and names no consumer, and the notification
 * profile keeps its own words (RB1B-10).
 */
final class RewardHeldRuleTrigger implements RuleTrigger, ProvidesCollaborator, ProvidesProperty
{
    use WithNoArgDefinitions;
    use WithRuleTriggerDedupeKey;

    public static function getId(): string
    {
        return CoreRuleTriggerIds::REWARD_HELD;
    }

    public function getName(): string
    {
        return 'Reward held for review';
    }

    public function getDescription(): string
    {
        return 'A sale earns a collaborator a reward in a currency the program does not pay in, so Siren holds the reward until an admin approves or rejects it.';
    }

    public function getGroup(): string
    {
        return RuleTriggerGroups::REWARDS;
    }

    public function getTriggeringEvents(): array
    {
        return [RewardHeldForReview::class];
    }

    public function subjects(Event $event, array $args): array
    {
        if (!($event instanceof RewardHeldForReview)) {
            return [];
        }

        return [
            new RuleTriggerSubject(
                self::getId(),
                $args,
                collaboratorId: $event->collaboratorId,
                propertyId: $event->propertyId,
                transactionId: $event->transactionId,
                recordIds: $this->recordIdsOf([RuleTriggerSubject::RECORD_OBLIGATION => $event->getObligationIds()])
            ),
        ];
    }
}
