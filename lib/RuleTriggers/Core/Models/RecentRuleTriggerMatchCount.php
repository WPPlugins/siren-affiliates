<?php

namespace Siren\RuleTriggers\Core\Models;

/**
 * How many recent happenings a rule's trigger settings match (RB3-B5).
 *
 * `count` happenings in the last `days` days matched. When `capped` is true,
 * more happened than were read, so `count` is a floor and an editor says
 * "at least". `noun` names a happening for `count`, such as "rewards".
 */
final class RecentRuleTriggerMatchCount
{
    public function __construct(
        public readonly int $count,
        public readonly bool $capped,
        public readonly string $noun,
        public readonly int $days
    ) {
    }

    /**
     * @return array{days: int, count: int, capped: bool, noun: string}
     */
    public function toArray(): array
    {
        return ['days' => $this->days, 'count' => $this->count, 'capped' => $this->capped, 'noun' => $this->noun];
    }
}
