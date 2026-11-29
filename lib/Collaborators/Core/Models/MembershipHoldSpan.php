<?php

namespace Siren\Collaborators\Core\Models;

use DateTimeInterface;

/**
 * When one hold began and ended, with when history recorded it, for
 * reading how long a person has been somewhere (slice 14, packet S14-P3).
 *
 * `startedAt` is null for a hold history wrote without a start, such as the
 * unknown hold the ledger gives a membership from before history.
 * `recordedAt` is when the hold's row was written, which always has a value.
 * `endSource` is the source of the cause that ended it, null while it is
 * open, so a reader can tell a hold the ledger ended as `unknown` (dead
 * weight, round 3, ruling 4) from one a person or a time limit ended.
 */
final class MembershipHoldSpan
{
    public function __construct(
        public readonly int $collaboratorId,
        public readonly ?DateTimeInterface $startedAt,
        public readonly ?DateTimeInterface $endedAt,
        public readonly DateTimeInterface $recordedAt,
        public readonly ?string $endSource = null
    ) {
    }
}
