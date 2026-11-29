<?php

namespace Siren\RuleTriggers\Core\Triggers;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Obligations\Core\Events\RewardEarned;
use Siren\RuleTriggers\Core\Interfaces\ChecksRuleTriggerArgs;
use Siren\RuleTriggers\Core\Interfaces\Provides\ProvidesCollaborator;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerActivityFacts;
use Siren\RuleTriggers\Core\Enums\SharedRuleTriggerIds;
use Siren\RuleTriggers\Core\Interfaces\RechecksRuleTriggerSettings;
use Siren\RuleTriggers\Core\Interfaces\RuleTrigger;
use Siren\RuleTriggers\Core\Models\RuleTriggerSubject;
use Siren\RuleTriggers\Core\Services\CoreRuleTriggerArgs;
use Siren\RuleTriggers\Core\Services\SharedRuleTriggerArgs;
use Siren\RuleTriggers\Core\Traits\WithArgDefinitions;
use Siren\RuleTriggers\Core\Traits\WithRuleTriggerDedupeKey;

/**
 * "Milestone reached" (design 09, section 3.3). It listens to
 * {@see RewardEarned} and fires when that event carries a collaborator
 * across a number of sales or an amount of lifetime earnings.
 *
 * Contract:
 * - It fires only on {@see RewardEarned}, which leaves out a reward worth
 *   nothing and a reward held for review.
 * - A held reward that an admin releases raises no event, so the release
 *   fires nothing, and from then on the reward counts toward both measures
 *   ({@see RuleTriggerActivityFacts}). A milestone that a release alone
 *   carries a collaborator across never fires: the release is silent, and
 *   the next reward starts at or past the setting. That is a known gap.
 * - Settings ({@see \Siren\RuleTriggers\Core\Services\SharedRuleTriggerArgs}):
 *   `sales`, or `earnings` with `currency`. A rule has exactly one of
 *   `sales` and `earnings`, which {@see checkArgs()} holds a save to:
 *   "Choose a number of sales or an amount of lifetime earnings.",
 *   "Choose sales or lifetime earnings, not both." (both under `sales`),
 *   and "Lifetime earnings need a currency." (under `currency`).
 * - `sales` matches when the sales before this event
 *   ({@see RuleTriggerActivityFacts::salesBefore()}, stopping at the
 *   setting) are below it and this sale brings them to it. An event from a
 *   distribution is no sale and never matches `sales`.
 * - `earnings` matches when the earnings before this event in `currency`
 *   ({@see RuleTriggerActivityFacts::earningsBefore()}, stopping at the
 *   setting) are below it and the event's rewards in that currency bring
 *   the sum to it or past it.
 * - Both reads leave out the event's own rewards and take the earliest of
 *   their created times as the cutoff, never the clock.
 * - An event that starts at or past the setting doesn't match, so each
 *   milestone fires on the crossing.
 * - A rule with neither setting gives no subject and reads nothing.
 * - The subject is shaped as reward earned's, without the Property, with
 *   the milestone it crossed under {@see RuleTriggerSubject::RECORD_MILESTONE}:
 *   `sales:{count}`, or `earnings:{CURRENCY}:{amount}`.
 * - Its key is the collaborator's and the milestone's: {@see getDedupeKey()}
 *   is the sha1 of `milestone_reached:{collaboratorId}:{milestone}`, not
 *   the shared formula. Two rewards scored at once can each cross one
 *   milestone and each give a subject. They share the key, so a consumer
 *   acts once. Two rules on one setting agree on the key, and rules on two
 *   settings have two.
 * - It answers from the rewards as they stand when it is asked. A
 *   redelivered event is judged again: if an earlier reward was deleted or
 *   added since, the answer follows the rewards now, and if the first
 *   delivery matched, the key stops a second act.
 * - Recheck answers null: a crossing can't be rebuilt from a stored
 *   subject once later rewards exist.
 * - A failed read reaches the consumer. Built without its reader it throws
 *   {@see \LogicException} for a rule with a setting.
 */
final class MilestoneReachedRuleTrigger implements RuleTrigger, RechecksRuleTriggerSettings, ProvidesCollaborator, ChecksRuleTriggerArgs
{
    use WithArgDefinitions;
    use WithRuleTriggerDedupeKey;

    public function __construct(protected ?RuleTriggerActivityFacts $activity = null)
    {
    }

    /**
     * @return list<\Siren\RuleTriggers\Core\Models\ArgDefinition>
     */
    public function getArgDefinitions(): array
    {
        return [SharedRuleTriggerArgs::sales(), SharedRuleTriggerArgs::earnings(), CoreRuleTriggerArgs::currency()];
    }

    public static function getId(): string
    {
        return SharedRuleTriggerIds::MILESTONE_REACHED;
    }

    public function getName(): string
    {
        return 'Milestone reached';
    }

    public function getDescription(): string
    {
        return 'A collaborator reaches a number of sales, or an amount of lifetime earnings, that you choose. It happens once, when a reward takes them to it.';
    }

    public function getGroup(): string
    {
        return 'Activity and milestones';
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

        $subjects = [];
        $sales = $args[SharedRuleTriggerArgs::SALES] ?? null;
        $earnings = $args[SharedRuleTriggerArgs::EARNINGS] ?? null;
        $currency = $args[CoreRuleTriggerArgs::CURRENCY] ?? null;

        // A distribution's share is no sale, so it has no sale to count.
        if ($sales !== null && $event->transactionId !== null && $this->crossesSales($event, (int) $sales)) {
            $subjects[] = $this->subjectOf($event, $args, 'sales:' . (int) $sales);
        }

        if ($earnings !== null && $currency !== null && $this->crossesEarnings($event, (int) $earnings, (string) $currency)) {
            $subjects[] = $this->subjectOf($event, $args, 'earnings:' . strtoupper((string) $currency) . ':' . (int) $earnings);
        }

        return $subjects;
    }

    /**
     * The collaborator's and the milestone's, so two rewards that cross one
     * milestone at once are one.
     *
     * @param array<string, mixed> $args Left out of the key.
     */
    public function getDedupeKey(Event $event, RuleTriggerSubject $subject, array $args): string
    {
        return sha1('milestone_reached:' . $subject->collaboratorId . ':' . ($subject->getRecordIds(RuleTriggerSubject::RECORD_MILESTONE)[0] ?? ''));
    }

    public function recheck(RuleTriggerSubject $subject, array $changed): ?bool
    {
        return null;
    }

    /** @inheritDoc */
    public function checkArgs(array $args): array
    {
        $sales = $args[SharedRuleTriggerArgs::SALES] ?? null;
        $earnings = $args[SharedRuleTriggerArgs::EARNINGS] ?? null;
        $currency = $args[CoreRuleTriggerArgs::CURRENCY] ?? null;

        if ($sales === null && $earnings === null) {
            return [SharedRuleTriggerArgs::SALES => 'Choose a number of sales or an amount of lifetime earnings.'];
        }

        if ($sales !== null && $earnings !== null) {
            return [SharedRuleTriggerArgs::SALES => 'Choose sales or lifetime earnings, not both.'];
        }

        if ($earnings !== null && $currency === null) {
            return [CoreRuleTriggerArgs::CURRENCY => 'Lifetime earnings need a currency.'];
        }

        return [];
    }

    /**
     * Whether this sale is the one that brings the collaborator's sales to
     * the setting: they are below it before, and this one reaches it.
     */
    private function crossesSales(RewardEarned $event, int $setting): bool
    {
        $before = $this->requireActivity()->salesBefore($event->collaboratorId, $event->getObligationIds(), $this->earliest($event), $setting);

        return $before < $setting && $before + 1 >= $setting;
    }

    /**
     * Whether this event's rewards in the currency take the collaborator's
     * lifetime earnings in it from below the setting to the setting or past
     * it.
     */
    private function crossesEarnings(RewardEarned $event, int $setting, string $currency): bool
    {
        $before = $this->requireActivity()->earningsBefore($event->collaboratorId, $currency, $event->getObligationIds(), $this->earliest($event), $setting);
        $now = 0;

        foreach ($event->obligations as $obligation) {
            if (strtoupper($obligation->getAwardType()) === strtoupper($currency)) {
                $now += $obligation->getValue();
            }
        }

        return $before < $setting && $before + $now >= $setting;
    }

    /**
     * The earliest created time of the event's rewards, so the read never
     * depends on the clock.
     */
    private function earliest(RewardEarned $event): \DateTimeImmutable
    {
        $earliest = null;

        foreach ($event->obligations as $obligation) {
            $created = \DateTimeImmutable::createFromMutable($obligation->getCreatedDate());
            $earliest = $earliest === null || $created < $earliest ? $created : $earliest;
        }

        return $earliest ?? throw new \LogicException('A reward earned event holds no reward to date the read by.');
    }

    /**
     * @param array<string, mixed> $args
     */
    private function subjectOf(RewardEarned $event, array $args, string $milestone): RuleTriggerSubject
    {
        return new RuleTriggerSubject(
            self::getId(),
            $args,
            collaboratorId: $event->collaboratorId,
            transactionId: $event->transactionId,
            recordIds: $this->recordIdsOf([
                RuleTriggerSubject::RECORD_OBLIGATION => $event->getObligationIds(),
                RuleTriggerSubject::RECORD_DISTRIBUTION => $event->distributionId === null ? [] : [$event->distributionId],
                RuleTriggerSubject::RECORD_MILESTONE => [$milestone],
            ])
        );
    }

    private function requireActivity(): RuleTriggerActivityFacts
    {
        return $this->activity ?? throw new \LogicException('The milestone reached rule trigger needs an activity reader to apply its settings.');
    }
}
