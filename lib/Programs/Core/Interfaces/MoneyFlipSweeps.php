<?php

namespace Siren\Programs\Core\Interfaces;

use DateTimeImmutable;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Programs\Core\Models\MoneyAssumption;
use Siren\Programs\Core\Models\MoneyCause;
use Siren\Programs\Core\Models\MoneyFlipSweep;

/**
 * The open sweeps of this org (table `moneyFlipSweeps`, per org), each a
 * change to everyone one program or distributor reaches, read through in
 * batches by {@see \Siren\Programs\Core\Services\MoneyFlips::sweep()}.
 *
 * Packet pkt/money-flips.
 */
interface MoneyFlipSweeps
{
    /**
     * @param MoneyFlipSweep::FLIP|MoneyFlipSweep::RELEASE $kind
     * @return int The sweep's id.
     * @throws DatastoreErrorException
     */
    public function open(string $kind, MoneyAssumption $source, MoneyCause $cause, DateTimeImmutable $now): int;

    /**
     * Opens one sweep for named collaborators added to records, in one write
     * however many there are.
     *
     * @param list<int> $collaboratorIds
     * @param non-empty-list<MoneyCause> $added
     * @return int The sweep's id.
     * @throws DatastoreErrorException
     */
    public function openAdd(array $collaboratorIds, array $added, DateTimeImmutable $now): int;

    /**
     * The oldest open, live sweep whose next attempt is due, or null.
     *
     * @throws DatastoreErrorException
     */
    public function next(DateTimeImmutable $now): ?MoneyFlipSweep;

    /**
     * The sources of every open flip sweep, oldest first, which the answer
     * before each member's change leaves out.
     *
     * @return list<MoneyAssumption>
     * @throws DatastoreErrorException
     */
    public function openFlipSources(): array;

    /**
     * Moves the cursor from $from to $to, only when it still reads $from
     * (KB 589 D2).
     *
     * @return bool Whether this call moved it.
     * @throws DatastoreErrorException
     */
    public function advance(int $sweepId, int $from, int $to): bool;

    /**
     * Closes a sweep whose members are all done.
     *
     * @throws DatastoreErrorException
     */
    public function close(int $sweepId): void;

    /**
     * Records a failed batch, with the same backoff and cap as a claim.
     *
     * @throws DatastoreErrorException
     */
    public function failed(int $sweepId, DateTimeImmutable $now, DateTimeImmutable $nextAttemptAt, int $maxAttempts): MoneyFlipSweep;

    /**
     * Every dead sweep in this org.
     *
     * @return list<MoneyFlipSweep>
     * @throws DatastoreErrorException
     */
    public function dead(): array;
}
