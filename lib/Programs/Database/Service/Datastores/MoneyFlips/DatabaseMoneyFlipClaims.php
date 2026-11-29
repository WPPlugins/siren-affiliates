<?php

namespace Siren\Programs\Database\Service\Datastores\MoneyFlips;

use DateTimeImmutable;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Core\Interfaces\SetIfEqualsStrategy;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Programs\Core\Interfaces\MoneyFlipClaims;
use Siren\Programs\Core\Models\MoneyCause;
use Siren\Programs\Core\Models\MoneyFlipClaim;

/**
 * {@see MoneyFlipClaims} on the per-org `moneyFlipClaims` table. `claim()` is
 * one INSERT that the unique key refuses for a second claim, read as "already
 * claimed", never as a failure. `due()` takes each claim with an UPDATE whose
 * WHERE names the `claimedAt` it read.
 *
 * `claimedAt` is when the claim was made or last taken. `nextAttemptAt` is set
 * only by a failed raise, so a claim is due again in one of two ways:
 *
 * - After a failure, once `nextAttemptAt` has come and the claim has not been
 *   taken since (`claimedAt` is still before it).
 * - Otherwise, once its lease has run out: `claimedAt` is older than the
 *   lease allows. This covers a worker that died between claim and raise.
 *
 * Taking a claim moves `claimedAt` to now, which ends the first case and
 * starts a new lease for the second.
 *
 * Packet pkt/mo-flips.
 */
class DatabaseMoneyFlipClaims implements MoneyFlipClaims
{
    use ReadsMoneyFlipRows;

    /** How many unraised claims `due()` reads in one query. */
    protected const PAGE = 200;

    public function __construct(
        DatabaseServiceProvider $database,
        /** @phpstan-ignore phpnomad.database.concreteTableHint (the SQL reads this table, with conditional writes no datastore offers) */
        protected MoneyFlipClaimsTable $table,
        TenantScopingStrategy $tenantScoping,
        SetIfEqualsStrategy $setIfEquals,
    ) {
        $this->database = $database;
        $this->tenantScoping = $tenantScoping;
        $this->setIfEquals = $setIfEquals;
    }

    public function claim(int $collaboratorId, MoneyCause $cause, DateTimeImmutable $now): ?MoneyFlipClaim
    {
        try {
            $id = $this->insertRow($this->table, [
                'collaboratorId' => $collaboratorId,
                'causeType' => $cause->type,
                'causeId' => $cause->id,
                'claimedAt' => $this->utc($now),
                'attempts' => 0,
            ]);
        } catch (DatastoreErrorException $e) {
            // The unique key refuses a second claim for her. Whoever inserted
            // first owns the flip, so this is an answer, not a failure. Any
            // other refusal leaves her with no claim and is thrown on.
            if ($this->find($collaboratorId) !== null) {
                return null;
            }

            throw $e;
        }

        return new MoneyFlipClaim($id, $collaboratorId, $cause, $now, null, 0, null, null);
    }

    public function markRaised(int $claimId, DateTimeImmutable $now): void
    {
        $this->writeRow($this->table, $claimId, ['raisedAt' => $this->utc($now)]);
    }

    public function failed(int $claimId, DateTimeImmutable $now, DateTimeImmutable $nextAttemptAt, int $maxAttempts): MoneyFlipClaim
    {
        $row = $this->rowWithId($this->table, $claimId);

        if ($row === null) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a datastore failure for the log or a JSON error response; never echoed as HTML.
            throw new DatastoreErrorException(\esc_html('Money flip claim ' . $claimId . ' is gone, so its failed raise could not be recorded.'));
        }

        $attempts = (int) $row['attempts'] + 1;

        $this->writeRow($this->table, $claimId, [
            'attempts' => $attempts,
            'nextAttemptAt' => $this->utc($nextAttemptAt),
            'deadAt' => $attempts >= $maxAttempts ? $this->utc($now) : null,
        ]);

        $after = $this->rowWithId($this->table, $claimId);

        if ($after === null) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a datastore failure for the log or a JSON error response; never echoed as HTML.
            throw new DatastoreErrorException(\esc_html('Money flip claim ' . $claimId . ' is gone, so its failed raise could not be recorded.'));
        }

        return $this->toClaim($after);
    }

    public function due(DateTimeImmutable $now, DateTimeImmutable $leaseEndsBefore, int $limit): array
    {
        $taken = [];

        for ($offset = 0; count($taken) < $limit; $offset += self::PAGE) {
            $rows = $this->rows($this->table, [['raisedAt', 'IS NULL'], ['deadAt', 'IS NULL']], 'claimedAt', self::PAGE, $offset > 0 ? $offset : null);

            foreach ($rows as $row) {
                if (count($taken) >= $limit) {
                    break;
                }

                $claim = $this->toClaim($row);

                if (!$this->isDue($claim, $now, $leaseEndsBefore)) {
                    continue;
                }

                // Only the worker whose read of `claimedAt` is still true takes it.
                if ($this->setWhileEquals($this->table, $claim->id, 'claimedAt', $this->utc($claim->claimedAt), $this->utc($now))) {
                    $taken[] = new MoneyFlipClaim($claim->id, $claim->collaboratorId, $claim->cause, $now, null, $claim->attempts, $claim->nextAttemptAt, null);
                }
            }

            if (count($rows) < self::PAGE) {
                break;
            }
        }

        return $taken;
    }

    public function release(array $collaboratorIds): void
    {
        if ($collaboratorIds === []) {
            return;
        }

        foreach ($collaboratorIds as $collaboratorId) {
            $row = $this->rows($this->table, [['collaboratorId', '=', $collaboratorId]], 'id', 1)[0] ?? null;

            if ($row !== null) {
                $this->deleteRow($this->table, (int) $row['id']);
            }
        }
    }

    public function find(int $collaboratorId): ?MoneyFlipClaim
    {
        $row = $this->rows($this->table, [['collaboratorId', '=', $collaboratorId]], 'id', 1)[0] ?? null;

        return $row === null ? null : $this->toClaim($row);
    }

    public function dead(): array
    {
        return array_map(fn(array $row): MoneyFlipClaim => $this->toClaim($row), $this->rows($this->table, [['deadAt', 'IS NOT NULL']]));
    }

    public function revive(int $claimId, DateTimeImmutable $now): void
    {
        $row = $this->rowWithId($this->table, $claimId);

        if ($row === null || $row['deadAt'] === null) {
            return;
        }

        // Due now: its next attempt is now, and it was last taken a second before.
        $this->writeRow($this->table, $claimId, [
            'attempts' => 0,
            'nextAttemptAt' => $this->utc($now),
            'claimedAt' => $this->utc($now->modify('-1 second')),
            'deadAt' => null,
        ]);
    }

    /**
     * @param array<string, mixed> $row
     */
    protected function toClaim(array $row): MoneyFlipClaim
    {
        return new MoneyFlipClaim(
            (int) $row['id'],
            (int) $row['collaboratorId'],
            $this->causeOf((string) $row['causeType'], (int) $row['causeId']),
            $this->fromUtc($row['claimedAt']) ?? new DateTimeImmutable('@0'),
            $this->fromUtc($row['raisedAt'] ?? null),
            (int) $row['attempts'],
            $this->fromUtc($row['nextAttemptAt'] ?? null),
            $this->fromUtc($row['deadAt'] ?? null),
        );
    }

    protected function isDue(MoneyFlipClaim $claim, DateTimeImmutable $now, DateTimeImmutable $leaseEndsBefore): bool
    {
        if ($claim->nextAttemptAt !== null && $claim->nextAttemptAt > $claim->claimedAt) {
            return $claim->nextAttemptAt <= $now;
        }

        return $claim->claimedAt <= $leaseEndsBefore;
    }
}
