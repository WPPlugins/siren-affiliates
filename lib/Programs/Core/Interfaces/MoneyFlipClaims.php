<?php

namespace Siren\Programs\Core\Interfaces;

use DateTimeImmutable;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Programs\Core\Models\MoneyCause;
use Siren\Programs\Core\Models\MoneyFlipClaim;

/**
 * The money flip claims, one row per collaborator in this org whose flip to
 * "pays money" was claimed (table `moneyFlipClaims`, per org, a unique key on
 * the collaborator). The claim is what makes the flip event go out at least
 * once and at most once per flip (KB 572, KB 589 D2):
 *
 * - {@see claim()} inserts the row only when none exists. Two writes that
 *   both read "no" both try, and the unique key lets one win. A row that
 *   already exists means the flip was claimed, so the caller raises nothing.
 * - The caller raises the event, then calls {@see markRaised()}.
 * - A claim left unraised, by a crash or a listener that threw, comes back
 *   from {@see due()} once its lease runs out, so the sweep raises it again
 *   with the same claim id, and so the same idempotency key.
 * - {@see release()} deletes her claim when her answer goes back to no, so a
 *   later flip raises again.
 *
 * Every method reads and writes the current org's rows only.
 *
 * Packet pkt/money-flips.
 */
interface MoneyFlipClaims
{
    /**
     * Inserts her claim when she has none.
     *
     * @return MoneyFlipClaim|null The new claim, or null when one already existed.
     * @throws DatastoreErrorException
     */
    public function claim(int $collaboratorId, MoneyCause $cause, DateTimeImmutable $now): ?MoneyFlipClaim;

    /**
     * Records that the claim's event went out.
     *
     * @throws DatastoreErrorException
     */
    public function markRaised(int $claimId, DateTimeImmutable $now): void;

    /**
     * Records a failed raise: one more attempt, the next one after the
     * backoff, and dead once the attempts reach $maxAttempts. It also ends
     * the claim's lease, since the worker that held it is done with it, so
     * the claim is due again at $nextAttemptAt alone.
     *
     * @return MoneyFlipClaim The claim as it now stands.
     * @throws DatastoreErrorException
     */
    public function failed(int $claimId, DateTimeImmutable $now, DateTimeImmutable $nextAttemptAt, int $maxAttempts): MoneyFlipClaim;

    /**
     * Takes up to $limit unraised, live claims that are due, oldest first. A
     * claim with a recorded failure is due at its next attempt. A claim with
     * none, whose worker died between claim and raise, is due once its lease
     * ran out before $leaseEndsBefore. Taking a claim starts a new lease. Each is
     * taken with a conditional update on the `claimedAt` it read, so two
     * workers never take the same claim.
     *
     * @return list<MoneyFlipClaim>
     * @throws DatastoreErrorException
     */
    public function due(DateTimeImmutable $now, DateTimeImmutable $leaseEndsBefore, int $limit): array;

    /**
     * Deletes the claims of these collaborators.
     *
     * @param list<int> $collaboratorIds
     * @throws DatastoreErrorException
     */
    public function release(array $collaboratorIds): void;

    /**
     * Her claim, or null.
     *
     * @throws DatastoreErrorException
     */
    public function find(int $collaboratorId): ?MoneyFlipClaim;

    /**
     * Every dead claim in this org, so an operator can see what never went out.
     *
     * @return list<MoneyFlipClaim>
     * @throws DatastoreErrorException
     */
    public function dead(): array;

    /**
     * Brings a dead claim back with no attempts, due now, so the next sweep
     * raises it with the same claim id. This is the operator's way to settle
     * a flip that never went out. A dead claim also blocks nothing: when her
     * answer goes back to no it is released like any other.
     *
     * @throws DatastoreErrorException
     */
    public function revive(int $claimId, DateTimeImmutable $now): void;
}
