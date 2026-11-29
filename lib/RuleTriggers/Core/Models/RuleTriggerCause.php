<?php

namespace Siren\RuleTriggers\Core\Models;

/**
 * What caused a happening, so a consumer can refuse a loop, such as an
 * enrollment that triggers a rule that enrolls again.
 *
 * The dispatcher reads it from an event that carries one
 * ({@see \Siren\RuleTriggers\Core\Interfaces\CarriesRuleTriggerCause}), and
 * every other event's is `unknown` at depth 0.
 *
 * **Depth.** A change a person, form, recipe or migration made is depth 0.
 * A consumer that acts on a happening at depth N, and whose act raises an
 * event, raises it at N + 1 (N666). {@see MAX_DEPTH} is the deepest a
 * happening may be:
 * - every consumer refuses a happening deeper than it ({@see isTooDeep()}),
 *   logging a warning and doing nothing;
 * - a consumer whose act raises events, such as an enroller, doesn't act on
 *   a happening at {@see MAX_DEPTH} ({@see canCauseMore()}), so nothing it
 *   raises is ever deeper than the limit.
 * A notification or notice raises no event, so it acts at any depth up to
 * the limit.
 */
final class RuleTriggerCause
{
    public const PERSON = 'person';
    public const FORM = 'form';
    public const RECIPE = 'recipe';
    public const RULE = 'rule';
    public const MIGRATION = 'migration';
    public const UNKNOWN = 'unknown';

    /** The deepest chain of rule-caused happenings any consumer acts on (N666). */
    public const MAX_DEPTH = 5;

    /**
     * @param string $type One of the constants above.
     * @param int $depth How many rule-caused happenings led here. 0 for one a person or Siren caused.
     * @param string|null $consumerId The consumer whose rule caused it, for a rule cause.
     * @param int|null $ruleId The rule that caused it, for a rule cause.
     */
    public function __construct(
        public readonly string $type = self::UNKNOWN,
        public readonly int $depth = 0,
        public readonly ?string $consumerId = null,
        public readonly ?int $ruleId = null
    ) {
        if ($depth < 0) {
            throw new \InvalidArgumentException('A cause depth is never below 0.');
        }
    }

    public static function unknown(): self
    {
        return new self();
    }

    /** Whether the happening is deeper than {@see MAX_DEPTH}, so no consumer acts on it. */
    public function isTooDeep(): bool
    {
        return $this->depth > self::MAX_DEPTH;
    }

    /** Whether a consumer whose act raises events may act, so its events stay within {@see MAX_DEPTH}. */
    public function canCauseMore(): bool
    {
        return $this->depth < self::MAX_DEPTH;
    }
}
