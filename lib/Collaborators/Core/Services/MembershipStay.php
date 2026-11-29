<?php

namespace Siren\Collaborators\Core\Services;

use DateTimeInterface;
use Siren\Collaborators\Core\Enums\MembershipSource;
use Siren\Collaborators\Core\Models\MembershipHoldSpan;

/**
 * When a person's current, unbroken stay in one place began, as the
 * membership history proves it. The one rule every reader of a stay uses:
 * the "in a program for at least N days" condition and the collaborator
 * page's membership history, so the two never disagree (slice 26).
 *
 * - A hold's proven start is its `startedAt`, or, for a hold history wrote
 *   with no start (the unknown hold of a membership from before history, or
 *   a migration hold that came without one), the moment its row was
 *   written: history proves the person was there at least since then.
 * - The stay starts at the earliest proven start among the open holds.
 * - Any ended hold whose end is at or after that start and whose proven
 *   start is earlier moves the stay's start back to it, again and again
 *   until none does, except a hold whose end source is `unknown` (round 3,
 *   ruling 4). The ledger ends dead weight, an open hold with no row that a
 *   failed removal left, as `unknown` at the instant the next add opens its
 *   hold, so such an end shows nothing about whether the person stayed in,
 *   and never bridges. So a time limit's renewal (one hold ends as the next
 *   begins) and an earlier hold that ended while a later one kept the
 *   person in never restart the stay. A hold that ended before the stay
 *   began is a stay of its own, so a person who left and came back counts
 *   from their return.
 * - With no open hold, nothing proves a stay.
 *
 * It reads nothing: the caller hands it the spans of one person at one
 * place. Each pass moves the start back or stops, and a span moves it at
 * most once, so it takes at most one pass a span.
 */
final class MembershipStay
{
    /**
     * The span whose proven start the stay begins at, or null when no open
     * span proves one. Of several with that start, the first given.
     *
     * @param list<MembershipHoldSpan> $spans
     */
    public static function firstOf(array $spans): ?MembershipHoldSpan
    {
        $first = null;

        foreach ($spans as $span) {
            if ($span->endedAt === null && ($first === null || self::provenStart($span) < self::provenStart($first))) {
                $first = $span;
            }
        }

        if ($first === null) {
            return null;
        }

        for ($pass = 0, $passes = count($spans); $pass <= $passes; $pass++) {
            $moved = false;

            foreach ($spans as $span) {
                if (
                    $span->endedAt !== null
                    && $span->endSource !== MembershipSource::Unknown->value
                    && $span->endedAt >= self::provenStart($first)
                    && self::provenStart($span) < self::provenStart($first)
                ) {
                    $first = $span;
                    $moved = true;
                }
            }

            if (!$moved) {
                break;
            }
        }

        return $first;
    }

    /**
     * When the stay began, or null when no open span proves one.
     *
     * @param list<MembershipHoldSpan> $spans
     */
    public static function since(array $spans): ?DateTimeInterface
    {
        $first = self::firstOf($spans);

        return $first === null ? null : self::provenStart($first);
    }

    /** The hold's start, or when its row was written when history gave it none. */
    public static function provenStart(MembershipHoldSpan $span): DateTimeInterface
    {
        return $span->startedAt ?? $span->recordedAt;
    }
}
