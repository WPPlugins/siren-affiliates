<?php

namespace Siren\RuleTriggers\Core\Triggers;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Obligations\Core\Events\RewardEarned;
use Siren\RuleTriggers\Core\Interfaces\Provides\ProvidesCollaborator;
use Siren\RuleTriggers\Core\Interfaces\Provides\ProvidesProperty;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerActivityFacts;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerFacts;
use Siren\RuleTriggers\Core\Enums\SharedRuleTriggerIds;
use Siren\RuleTriggers\Core\Interfaces\RechecksRuleTriggerSettings;
use Siren\RuleTriggers\Core\Interfaces\RuleTrigger;
use Siren\RuleTriggers\Core\Models\RuleTriggerSubject;
use Siren\RuleTriggers\Core\Services\CoreRuleTriggerArgs;
use Siren\RuleTriggers\Core\Traits\WithArgDefinitions;
use Siren\RuleTriggers\Core\Traits\WithRuleTriggerDedupeKey;

/**
 * "First reward earned" (design 09, section 3.3). It listens to
 * {@see RewardEarned} and fires only for a collaborator's first reward.
 *
 * Contract:
 * - It fires only on {@see RewardEarned}, which leaves out a reward worth
 *   nothing and a reward held for review. Neither is a first reward.
 * - A held reward that an admin releases raises no event, so the release
 *   fires nothing. From then on the reward counts as earned before
 *   ({@see RuleTriggerActivityFacts}). So a collaborator whose first reward
 *   was held and then released never gets a first reward: the release is
 *   silent, and their next reward isn't first. That is a known gap.
 *   Announcing a release would close it, and that belongs to the reward
 *   hold code.
 * - One subject, shaped as reward earned's (collaborator, Property,
 *   transaction, the rewards under `obligation`, the pay period under
 *   `distribution`), when no earlier reward of theirs counts as earned:
 *   {@see RuleTriggerActivityFacts::earnedBefore()} for the event's own
 *   rewards and the earliest of their created times answers false. The
 *   clock never decides it.
 * - Any earlier reward that counts gives no subject.
 * - It reads that one fact for every reward earned, with or without
 *   settings, in an org where a rule uses the trigger.
 * - Setting: `programs` ({@see \Siren\RuleTriggers\Core\Services\CoreRuleTriggerArgs}),
 *   the programs behind the event's conversions
 *   ({@see RuleTriggerFacts::programIdsOfConversions()}), read only when
 *   set. A first reward from another program doesn't match, and no later
 *   reward is a first one.
 * - Its key is the collaborator's alone: {@see getDedupeKey()} is the sha1
 *   of `first_reward_earned:{collaboratorId}`, not the shared formula. Two
 *   sales scored at once can each see no earlier reward and each give a
 *   subject. They share the key, so a consumer acts once.
 * - It answers from the rewards as they stand when it is asked. A
 *   redelivered event is judged again: if an earlier reward has appeared
 *   since, it no longer matches, and if the first delivery matched, the key
 *   stops a second act.
 * - A failed read reaches the consumer. Built without its readers it
 *   throws {@see \LogicException}.
 * - Recheck: `programs` from the rewards' programs
 *   ({@see RuleTriggerFacts::programIdsOfObligations()}).
 */
final class FirstRewardEarnedRuleTrigger implements RuleTrigger, RechecksRuleTriggerSettings, ProvidesCollaborator, ProvidesProperty
{
    use WithArgDefinitions;
    use WithRuleTriggerDedupeKey;

    public function __construct(
        protected ?RuleTriggerActivityFacts $activity = null,
        protected ?RuleTriggerFacts $facts = null
    ) {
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
        return SharedRuleTriggerIds::FIRST_REWARD_EARNED;
    }

    public function getName(): string
    {
        return 'First reward earned';
    }

    public function getDescription(): string
    {
        return 'A collaborator earns their first reward ever, from a sale or a scheduled distribution.';
    }

    public function getGroup(): string
    {
        return 'Rewards';
    }

    public function getTriggeringEvents(): array
    {
        return [RewardEarned::class];
    }

    public function subjects(Event $event, array $args): array
    {
        if (!($event instanceof RewardEarned) || $event->obligations === []) {
            return [];
        }

        $earliest = null;

        foreach ($event->obligations as $obligation) {
            $created = \DateTimeImmutable::createFromMutable($obligation->getCreatedDate());
            $earliest = $earliest === null || $created < $earliest ? $created : $earliest;
        }

        if ($this->requireActivity()->earnedBefore($event->collaboratorId, $event->getObligationIds(), $earliest)) {
            return [];
        }

        if (($args[CoreRuleTriggerArgs::PROGRAMS] ?? null) !== null) {
            $programs = $event->conversionIds === [] ? [] : $this->requireFacts()->programIdsOfConversions(array_values($event->conversionIds));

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
                transactionId: $event->transactionId,
                recordIds: $this->recordIdsOf([
                    RuleTriggerSubject::RECORD_OBLIGATION => $event->getObligationIds(),
                    RuleTriggerSubject::RECORD_DISTRIBUTION => $event->distributionId === null ? [] : [$event->distributionId],
                ])
            ),
        ];
    }

    /**
     * The collaborator's alone, so two first rewards scored at once are one.
     *
     * @param array<string, mixed> $args Left out of the key.
     */
    public function getDedupeKey(Event $event, RuleTriggerSubject $subject, array $args): string
    {
        return sha1('first_reward_earned:' . $subject->collaboratorId);
    }

    public function recheck(RuleTriggerSubject $subject, array $changed): bool
    {
        if (array_key_exists(CoreRuleTriggerArgs::PROGRAMS, $changed)) {
            $ids = array_map('intval', $subject->getRecordIds(RuleTriggerSubject::RECORD_OBLIGATION));
            $programs = $ids === [] ? [] : $this->requireFacts()->programIdsOfObligations($ids);

            if (!CoreRuleTriggerArgs::namesAny($changed, CoreRuleTriggerArgs::PROGRAMS, $programs)) {
                return false;
            }
        }

        return true;
    }

    private function requireActivity(): RuleTriggerActivityFacts
    {
        return $this->activity ?? throw new \LogicException('The first reward earned rule trigger needs an activity reader to tell whether a reward came before.');
    }

    private function requireFacts(): RuleTriggerFacts
    {
        return $this->facts ?? throw new \LogicException('The first reward earned rule trigger needs a facts reader to apply its settings.');
    }
}
