<?php

namespace Siren\RuleTriggers\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Core\Support\ShippedCode;
use Siren\RuleTriggers\Core\Interfaces\RecentRuleTriggerEvents;
use Siren\RuleTriggers\Core\Interfaces\RuleTrigger;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerStorageService;
use Siren\RuleTriggers\Core\Models\ArgDefinition;
use Siren\RuleTriggers\Core\Models\RecentRuleTriggerMatchCount;
use Siren\RuleTriggers\Core\Models\RuleTriggerCause;
use Siren\RuleTriggers\Core\Services\RuleTriggerSubjects;

/**
 * Counts how many happenings of a trigger in the last N days a rule's
 * settings would have matched: the editor's match count, such as "9 rewards
 * in the last 30 days match these settings" (design 5.4, GAP row 6, RB3-B5).
 *
 * - A trigger no source serves ({@see RecentRuleTriggerEvents}) counts
 *   nothing: {@see count()} answers null, and the editor shows no count. So
 *   does an id this build doesn't register.
 * - It reads at most {@see LIMIT} of the most recent happenings. When more
 *   happened, the answer is `capped`, and its count is a floor.
 * - Each happening is replayed through {@see RuleTriggerSubjects::for()}
 *   with the settings and an unknown cause at depth 0, exactly as the
 *   dispatcher asks it live. A happening counts when it gives at least one
 *   subject. So the count can't disagree with what the trigger matches, the
 *   extensions' settings included.
 * - A setting this build can't check is never a true zero. Before reading
 *   any source it applies the test {@see RuleTriggerSubjects} applies at
 *   step 0: a key with a non-null value that neither the trigger's
 *   definitions nor an extension registered for it defines. When one is
 *   there, {@see count()} answers a count of null, reads no source and logs
 *   one warning, "This rule's trigger settings can't be checked on this
 *   build, so Siren can't count its recent matches.", with `triggerId` and
 *   `keys` (the unknown keys, sorted). The editor then shows no count rather
 *   than "No rewards match". Built without a logger, it still answers null.
 * - A throw from the source, the trigger or its facts reaches the caller.
 * - A setting that reads a record's state replays it as it is now, not as it
 *   was at the happening. The reward earned trigger's `rewardStatus` is the
 *   one today: a reward approved since it was earned counts for "Approved",
 *   since the status a reward had when it was earned isn't kept (RB1b's
 *   CoreRuleTriggerArgs). So the count is a guide to the settings, not a
 *   record of what a rule would have sent.
 *
 * Its settings are about happenings, so no audience, scope or condition
 * narrows the count. It names no consumer.
 */
class RecentRuleTriggerMatches
{
    /** The most happenings one count reads. */
    public const LIMIT = 200;

    /** The window the editor's count covers. */
    public const DAYS = 30;

    public function __construct(
        protected RuleTriggerStorageService $triggers,
        protected RuleTriggerSubjects $subjects,
        protected RecentRewardsEarned $rewardsEarned,
        protected ?LoggerStrategy $logger = null
    ) {
    }

    /**
     * Contract (RB3-B5): RecentRuleTriggerMatchesTest and
     * RecentRuleTriggerMatchesFlowTest.
     *
     * @param array<string, mixed> $args The rule's settings, as checked.
     * @throws DatastoreErrorException
     */
    public function count(string $triggerId, array $args, int $days = self::DAYS): ?RecentRuleTriggerMatchCount
    {
        $source = $this->sourceFor($triggerId);
        $trigger = $this->triggers->get($triggerId);

        if ($source === null || $trigger === null) {
            return null;
        }

        $unknown = $this->unknownKeys($trigger, $args);

        if ($unknown !== []) {
            $this->logger?->warning("This rule's trigger settings can't be checked on this build, so Siren can't count its recent matches.", [
                'triggerId' => $triggerId,
                'keys' => $unknown,
            ]);

            return null;
        }

        $read = $source->since(new \DateTimeImmutable("-{$days} days"), self::LIMIT);
        $cause = RuleTriggerCause::unknown();
        $matched = 0;

        foreach ($read['events'] as $event) {
            if ($this->subjects->for($trigger, $event, $args, $cause) !== []) {
                $matched++;
            }
        }

        return new RecentRuleTriggerMatchCount($matched, $read['capped'], $source->getNoun($matched), $days);
    }

    protected function sourceFor(string $triggerId): ?RecentRuleTriggerEvents
    {
        foreach ($this->sources() as $source) {
            if ($source->getTriggerId() === $triggerId) {
                return $source;
            }
        }

        return null;
    }

    /**
     * The keys with a non-null value that neither the trigger nor an
     * extension registered for it defines, sorted: the test
     * {@see RuleTriggerSubjects} applies at its step 0.
     *
     * @param array<string, mixed> $args
     * @return list<string>
     */
    protected function unknownKeys(RuleTrigger $trigger, array $args): array
    {
        $known = array_map(static fn(ArgDefinition $definition): string => $definition->key, $trigger->getArgDefinitions());

        foreach ($this->triggers->argExtensionsFor($trigger::getId()) as $extension) {
            foreach ($extension->getArgDefinitions() as $definition) {
                $known[] = $definition->key;
            }
        }

        $unknown = [];

        foreach ($args as $key => $value) {
            if ($value !== null && !in_array((string) $key, $known, true)) {
                $unknown[] = (string) $key;
            }
        }

        sort($unknown);

        return $unknown;
    }

    /**
     * The sources this build has, one per trigger. This list is the one
     * place a source joins: RB1c edits it to add its triggers' sources, and
     * so does any later slice that gives a trigger a count. A trigger with
     * no source here shows no count. Reward earned has none in a build that
     * doesn't ship distributions (Lite), so a share's reward is never
     * counted as a sale's.
     *
     * @return list<RecentRuleTriggerEvents>
     */
    protected function sources(): array
    {
        return ShippedCode::has(RecentRewardsEarned::ALLOCATIONS) ? [$this->rewardsEarned] : [];
    }
}
