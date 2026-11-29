<?php

namespace Siren\RuleTriggers\Core\Triggers;

use Siren\RuleTriggers\Core\Interfaces\RechecksRuleTriggerSettings;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Obligations\Core\Events\RewardEarned;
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
 * The {@see CoreRuleTriggerIds::REWARD_EARNED} trigger. It stands for the notification
 * trigger of the same id, with the same name, group and events. Its
 * description says when it fires and names no consumer, and the notification
 * profile keeps its own words (RB1B-10).
 *
 * Settings ({@see CoreRuleTriggerArgs}): `programs` (the programs behind the conversions, {@see RuleTriggerFacts::programIdsOfConversions()}), `products` (the sale's products, {@see RuleTriggerFacts::productIdsOfTransaction()}, matched against {@see RuleTriggerFacts::currentProductIds()} of the setting), `minimumAmount` and `currency`, `rewardStatus` and `afterQuietDays` ({@see RuleTriggerFacts::lastRewardBefore()}, before the earliest of the event's rewards' created dates).
 *
 * It reads facts only for a rule that has a setting needing one. Built
 * without a facts reader (by hand, in a test), such a setting throws
 * {@see \LogicException}, so a missing reader never passes or drops a
 * happening silently. The container always supplies one.
 *
 * Recheck ({@see RechecksRuleTriggerSettings}, RB1B-8): `programs` from the rewards' programs ({@see RuleTriggerFacts::programIdsOfObligations()}), since a stored subject keeps reward ids and not conversion ids, `products` from the subject's transaction, `minimumAmount` and `currency` from {@see RuleTriggerFacts::rewardsOf()}, and `afterQuietDays` from the earliest reward's created time and {@see RuleTriggerFacts::lastRewardBefore()}. `rewardStatus` answers null: the status a reward had when it was earned isn't kept, and its status now is a different fact.
 */
final class RewardEarnedRuleTrigger implements RuleTrigger, RechecksRuleTriggerSettings, ProvidesCollaborator, ProvidesProperty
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
        return [
            CoreRuleTriggerArgs::programs(),
            CoreRuleTriggerArgs::products(),
            CoreRuleTriggerArgs::minimumAmount(),
            CoreRuleTriggerArgs::currency(),
            CoreRuleTriggerArgs::rewardStatus(),
            CoreRuleTriggerArgs::afterQuietDays(),
        ];
    }

    public static function getId(): string
    {
        return CoreRuleTriggerIds::REWARD_EARNED;
    }

    public function getName(): string
    {
        return 'Reward earned';
    }

    public function getDescription(): string
    {
        return 'A sale or a scheduled distribution earns a collaborator rewards. One sale counts once for each collaborator it paid.';
    }

    public function getGroup(): string
    {
        return RuleTriggerGroups::REWARDS;
    }

    public function getTriggeringEvents(): array
    {
        return [RewardEarned::class];
    }

    public function subjects(Event $event, array $args): array
    {
        if (!($event instanceof RewardEarned)) {
            return [];
        }

        if (!$this->matchesEvent($event, $args)) {
            return [];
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

    public function recheck(RuleTriggerSubject $subject, array $changed): ?bool
    {
        $ids = array_map('intval', $subject->getRecordIds(RuleTriggerSubject::RECORD_OBLIGATION));
        $answer = true;
        $rewards = null;

        if (array_key_exists(CoreRuleTriggerArgs::PROGRAMS, $changed)) {
            $programs = $ids === [] ? [] : $this->requireFacts()->programIdsOfObligations($ids);

            if (!CoreRuleTriggerArgs::namesAny($changed, CoreRuleTriggerArgs::PROGRAMS, $programs)) {
                return false;
            }
        }

        if (array_key_exists(CoreRuleTriggerArgs::PRODUCTS, $changed)) {
            $products = $subject->transactionId === null ? [] : $this->requireFacts()->productIdsOfTransaction($subject->transactionId);

            if (!$this->namesCurrentProduct($changed, $products)) {
                return false;
            }
        }

        if (array_key_exists(CoreRuleTriggerArgs::MINIMUM_AMOUNT, $changed) || array_key_exists(CoreRuleTriggerArgs::CURRENCY, $changed)) {
            $rewards = $ids === [] ? [] : $this->requireFacts()->rewardsOf($ids);
            $sums = [];

            foreach ($rewards as $reward) {
                $sums[$reward['currency']] = ($sums[$reward['currency']] ?? 0) + $reward['amount'];
            }

            if (!$this->sumsReach($sums, $subject->args)) {
                return false;
            }
        }

        if (array_key_exists(CoreRuleTriggerArgs::AFTER_QUIET_DAYS, $changed)) {
            $rewards ??= $ids === [] ? [] : $this->requireFacts()->rewardsOf($ids);
            $created = array_map(static fn(array $reward): \DateTimeImmutable => $reward['createdAt'], $rewards);

            if (!$this->wentQuiet((int) $changed[CoreRuleTriggerArgs::AFTER_QUIET_DAYS], $subject->collaboratorId, $ids, $created)) {
                return false;
            }
        }

        if (array_key_exists(CoreRuleTriggerArgs::REWARD_STATUS, $changed)) {
            $answer = null;
        }

        return $answer;
    }

    /**
     * Whether the event passes every setting the rule has. Each fact is read
     * only for a rule whose settings need it.
     *
     * @param array<string, mixed> $args
     */
    private function matchesEvent(RewardEarned $event, array $args): bool
    {
        $present = static fn(string $key): bool => ($args[$key] ?? null) !== null;

        if ($present(CoreRuleTriggerArgs::PROGRAMS)) {
            $programs = $event->conversionIds === [] ? [] : $this->requireFacts()->programIdsOfConversions(array_values($event->conversionIds));

            if (!CoreRuleTriggerArgs::namesAny($args, CoreRuleTriggerArgs::PROGRAMS, $programs)) {
                return false;
            }
        }

        if ($present(CoreRuleTriggerArgs::PRODUCTS)) {
            $products = $event->transactionId === null ? [] : $this->requireFacts()->productIdsOfTransaction($event->transactionId);

            if (!$this->namesCurrentProduct($args, $products)) {
                return false;
            }
        }

        if ($present(CoreRuleTriggerArgs::MINIMUM_AMOUNT) || $present(CoreRuleTriggerArgs::CURRENCY)) {
            $sums = [];

            foreach ($event->obligations as $obligation) {
                $sums[$obligation->getAwardType()] = ($sums[$obligation->getAwardType()] ?? 0) + $obligation->getValue();
            }

            if (!$this->sumsReach($sums, $args)) {
                return false;
            }
        }

        if ($present(CoreRuleTriggerArgs::REWARD_STATUS)) {
            $statuses = array_map(static fn($obligation): string => $obligation->getStatus(), $event->obligations);

            if (!in_array($args[CoreRuleTriggerArgs::REWARD_STATUS], $statuses, true)) {
                return false;
            }
        }

        if ($present(CoreRuleTriggerArgs::AFTER_QUIET_DAYS)) {
            $created = array_map(static fn($obligation): \DateTimeImmutable => \DateTimeImmutable::createFromMutable($obligation->getCreatedDate()), $event->obligations);

            if (!$this->wentQuiet((int) $args[CoreRuleTriggerArgs::AFTER_QUIET_DAYS], $event->collaboratorId, $event->getObligationIds(), $created)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether any of the sale's products is one the setting names, each of
     * the setting's products followed to the product it was merged into.
     *
     * @param array<string, mixed> $args
     * @param list<int> $sold The sale's products as they are now.
     */
    private function namesCurrentProduct(array $args, array $sold): bool
    {
        $wanted = $args[CoreRuleTriggerArgs::PRODUCTS] ?? null;

        if ($wanted === null) {
            return true;
        }

        if ($sold === []) {
            return false;
        }

        return CoreRuleTriggerArgs::namesAny([CoreRuleTriggerArgs::PRODUCTS => $this->requireFacts()->currentProductIds(array_values(array_map('intval', (array) $wanted)))], CoreRuleTriggerArgs::PRODUCTS, $sold);
    }

    /**
     * Whether a currency's total reaches the minimum: the chosen currency's,
     * or with none chosen, any currency's. Currencies never add together. A
     * currency with no minimum needs a reward in it.
     *
     * @param array<string, int> $sums The rewards' total by currency.
     * @param array<string, mixed> $args
     */
    private function sumsReach(array $sums, array $args): bool
    {
        $currency = $args[CoreRuleTriggerArgs::CURRENCY] ?? null;
        $minimum = $args[CoreRuleTriggerArgs::MINIMUM_AMOUNT] ?? null;

        if ($currency !== null) {
            $sums = array_intersect_key($sums, [$currency => true]);
        }

        foreach ($sums as $sum) {
            if ($minimum === null || $sum >= $minimum) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the collaborator's last earlier reward is at least the given
     * number of days older than the earliest of these. A first reward ever
     * doesn't match. The comparison is in seconds, so 69 days and 23 hours
     * is not 70 days.
     *
     * @param list<int> $obligationIds
     * @param list<\DateTimeImmutable> $created When each of these rewards was created.
     */
    private function wentQuiet(int $days, ?int $collaboratorId, array $obligationIds, array $created): bool
    {
        if ($collaboratorId === null || $created === []) {
            return false;
        }

        $earliest = min($created);
        $last = $this->requireFacts()->lastRewardBefore($collaboratorId, $obligationIds, $earliest);

        return $last !== null && $earliest->getTimestamp() - $last->getTimestamp() >= $days * 86400;
    }

    private function requireFacts(): RuleTriggerFacts
    {
        return $this->facts ?? throw new \LogicException('The reward earned rule trigger needs a facts reader to apply its settings.');
    }
}
