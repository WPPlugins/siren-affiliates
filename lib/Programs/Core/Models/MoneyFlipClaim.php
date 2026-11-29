<?php

namespace Siren\Programs\Core\Models;

use DateTimeImmutable;

/**
 * One row of the money flip claims: the record that a collaborator's flip to
 * "pays money" in this org was claimed, and whether its event went out.
 *
 * - `id` is the claim id, part of the event's idempotency key.
 * - `cause` is what the flip is named for.
 * - `claimedAt` is when the claim was made or last taken for a retry.
 * - `raisedAt` is null until {@see \Siren\Programs\Core\Events\CollaboratorStartedEarningMoney}
 *   went out for it.
 * - `attempts` counts raises that failed. `nextAttemptAt` is when the next
 *   retry may run. `deadAt` is set once the attempts reach the cap, and then
 *   nothing retries it.
 */
final class MoneyFlipClaim
{
    public function __construct(
        public readonly int $id,
        public readonly int $collaboratorId,
        public readonly MoneyCause $cause,
        public readonly DateTimeImmutable $claimedAt,
        public readonly ?DateTimeImmutable $raisedAt,
        public readonly int $attempts,
        public readonly ?DateTimeImmutable $nextAttemptAt,
        public readonly ?DateTimeImmutable $deadAt,
    ) {
    }

    public function isDead(): bool
    {
        return $this->deadAt !== null;
    }
}
