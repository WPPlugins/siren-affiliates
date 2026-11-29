<?php

namespace Siren\RuleTriggers\Core\Triggers;

use Siren\RuleTriggers\Core\Interfaces\RechecksRuleTriggerSettings;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Obligations\Core\Events\RewardReversed;
use Siren\RuleTriggers\Core\Enums\CoreRuleTriggerIds;
use Siren\RuleTriggers\Core\Interfaces\Provides\ProvidesCollaborator;
use Siren\RuleTriggers\Core\Interfaces\Provides\ProvidesProperty;
use Siren\RuleTriggers\Core\Interfaces\RuleTrigger;
use Siren\RuleTriggers\Core\Models\RuleTriggerSubject;
use Siren\RuleTriggers\Core\Services\CoreRuleTriggerArgs;
use Siren\RuleTriggers\Core\Traits\WithArgDefinitions;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerFacts;
use Siren\RuleTriggers\Core\Traits\WithRuleTriggerDedupeKey;
use Siren\RuleTriggers\Core\Enums\RuleTriggerGroups;

/**
 * The {@see CoreRuleTriggerIds::REWARD_REVERSED} trigger. It stands for the notification
 * trigger of the same id, with the same name, group and events. Its
 * description says when it fires and names no consumer, and the notification
 * profile keeps its own words (RB1B-10).
 *
 * Settings ({@see CoreRuleTriggerArgs}): `programs`: the programs behind the reversed reward, {@see RuleTriggerFacts::programIdsOfObligations()}.
 *
 * It reads facts only for a rule that has a setting needing one. Built
 * without a facts reader (by hand, in a test), such a setting throws
 * {@see \LogicException}, so a missing reader never passes or drops a
 * happening silently. The container always supplies one.
 *
 * Recheck ({@see RechecksRuleTriggerSettings}, RB1B-8): `programs` from the reward's program ({@see RuleTriggerFacts::programIdsOfObligations()}).
 */
final class RewardReversedRuleTrigger implements RuleTrigger, RechecksRuleTriggerSettings, ProvidesCollaborator, ProvidesProperty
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
        return CoreRuleTriggerIds::REWARD_REVERSED;
    }

    public function getName(): string
    {
        return 'Reward reversed';
    }

    public function getDescription(): string
    {
        return 'A reward the collaborator earned is taken back: its sale was refunded, its conversion was rejected, or a merchant rejected it. Each reward counts on its own.';
    }

    public function getGroup(): string
    {
        return RuleTriggerGroups::REWARDS;
    }

    public function getTriggeringEvents(): array
    {
        return [RewardReversed::class];
    }

    public function subjects(Event $event, array $args): array
    {
        if (!($event instanceof RewardReversed)) {
            return [];
        }

        if (($args[CoreRuleTriggerArgs::PROGRAMS] ?? null) !== null) {
            $programs = $this->requireFacts()->programIdsOfObligations([$event->obligation->getId()]);

            if (!CoreRuleTriggerArgs::namesAny($args, CoreRuleTriggerArgs::PROGRAMS, $programs)) {
                return [];
            }
        }

        return [
            new RuleTriggerSubject(
                self::getId(),
                $args,
                collaboratorId: $event->collaboratorId,
                propertyId: $event->propertyId,
                recordIds: [RuleTriggerSubject::RECORD_OBLIGATION => [$event->obligation->getId()]]
            ),
        ];
    }

    public function recheck(RuleTriggerSubject $subject, array $changed): bool
    {
        $obligationIds = array_map('intval', $subject->getRecordIds(RuleTriggerSubject::RECORD_OBLIGATION));

        return CoreRuleTriggerArgs::namesAny($changed, CoreRuleTriggerArgs::PROGRAMS, $obligationIds === [] ? [] : $this->requireFacts()->programIdsOfObligations($obligationIds));
    }

    private function requireFacts(): RuleTriggerFacts
    {
        return $this->facts ?? throw new \LogicException('The reward reversed rule trigger needs a facts reader to apply its programs setting.');
    }
}
