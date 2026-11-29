<?php

namespace Siren\Programs\Database\Service\Datastores\MoneyFlips;

use DateTimeImmutable;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Core\Interfaces\SetIfEqualsStrategy;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Programs\Core\Interfaces\MoneyFlipSweeps;
use Siren\Programs\Core\Models\MoneyAssumption;
use Siren\Programs\Core\Models\MoneyCause;
use Siren\Programs\Core\Models\MoneyFlipSweep;

/**
 * {@see MoneyFlipSweeps} on the per-org `moneyFlipSweeps` table. A closed
 * sweep's row is deleted. `advance()` is one UPDATE whose WHERE names the
 * cursor the caller read, so a batch run twice moves it once.
 *
 * Packet pkt/mo-flips.
 */
class DatabaseMoneyFlipSweeps implements MoneyFlipSweeps
{
    use ReadsMoneyFlipRows;

    public function __construct(
        DatabaseServiceProvider $database,
        /** @phpstan-ignore phpnomad.database.concreteTableHint (the SQL reads this table, with conditional writes no datastore offers) */
        protected MoneyFlipSweepsTable $table,
        TenantScopingStrategy $tenantScoping,
        SetIfEqualsStrategy $setIfEquals,
    ) {
        $this->database = $database;
        $this->tenantScoping = $tenantScoping;
        $this->setIfEquals = $setIfEquals;
    }

    public function open(string $kind, MoneyAssumption $source, MoneyCause $cause, DateTimeImmutable $now): int
    {
        $attributes = [
            'kind' => $kind,
            'sourceType' => $source->type,
            'sourceId' => $source->id,
            'causeType' => $cause->type,
            'causeId' => $cause->id,
            'openedAt' => $this->utc($now),
            'attempts' => 0,
        ];

        if ($source->groupId !== null) {
            $attributes['sourceGroupId'] = $source->groupId;
        }

        return $this->insertRow($this->table, $attributes);
    }

    public function openAdd(array $collaboratorIds, array $added, DateTimeImmutable $now): int
    {
        $ids = array_values(array_unique(array_map('intval', $collaboratorIds)));
        sort($ids);
        $first = $added[0];

        return $this->insertRow($this->table, [
            'kind' => MoneyFlipSweep::ADD,
            'sourceType' => $first->type,
            'sourceId' => $first->id,
            'causeType' => $first->type,
            'causeId' => $first->id,
            'payload' => (string) json_encode(['ids' => $ids, 'added' => array_map(static fn(MoneyCause $cause): array => [$cause->type, $cause->id], $added)]),
            'openedAt' => $this->utc($now),
            'attempts' => 0,
        ]);
    }

    public function next(DateTimeImmutable $now): ?MoneyFlipSweep
    {
        foreach ($this->rows($this->table, [['deadAt', 'IS NULL']], 'openedAt') as $row) {
            $sweep = $this->toSweep($row);

            if ($sweep->nextAttemptAt === null || $sweep->nextAttemptAt <= $now) {
                return $sweep;
            }
        }

        return null;
    }

    public function openFlipSources(): array
    {
        $sources = [];

        foreach ($this->rows($this->table, [['kind', '=', MoneyFlipSweep::FLIP]], 'openedAt') as $row) {
            $source = $this->toSweep($row)->source;

            if ($source !== null) {
                $sources[] = $source;
            }
        }

        return $sources;
    }

    public function advance(int $sweepId, int $from, int $to): bool
    {
        return $this->setWhileEquals($this->table, $sweepId, 'cursorId', (string) $from, (string) $to);
    }

    public function close(int $sweepId): void
    {
        $this->deleteRow($this->table, $sweepId);
    }

    public function failed(int $sweepId, DateTimeImmutable $now, DateTimeImmutable $nextAttemptAt, int $maxAttempts): MoneyFlipSweep
    {
        $row = $this->rowWithId($this->table, $sweepId);

        if ($row === null) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a datastore failure for the log or a JSON error response; never echoed as HTML.
            throw new DatastoreErrorException(\esc_html('Money flip sweep ' . $sweepId . ' is gone, so its failed batch could not be recorded.'));
        }

        $attempts = (int) $row['attempts'] + 1;

        $this->writeRow($this->table, $sweepId, [
            'attempts' => $attempts,
            'nextAttemptAt' => $this->utc($nextAttemptAt),
            'deadAt' => $attempts >= $maxAttempts ? $this->utc($now) : null,
        ]);

        $after = $this->rowWithId($this->table, $sweepId);

        if ($after === null) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a datastore failure for the log or a JSON error response; never echoed as HTML.
            throw new DatastoreErrorException(\esc_html('Money flip sweep ' . $sweepId . ' is gone, so its failed batch could not be recorded.'));
        }

        return $this->toSweep($after);
    }

    public function dead(): array
    {
        return array_map(fn(array $row): MoneyFlipSweep => $this->toSweep($row), $this->rows($this->table, [['deadAt', 'IS NOT NULL']], 'openedAt'));
    }

    /**
     * @param array<string, mixed> $row
     */
    protected function toSweep(array $row): MoneyFlipSweep
    {
        $groupId = ($row['sourceGroupId'] ?? null) === null ? null : (int) $row['sourceGroupId'];

        $sourceId = (int) $row['sourceId'];
        $ids = [];
        $added = [];

        if ($row['kind'] === MoneyFlipSweep::ADD) {
            $payload = json_decode((string) ($row['payload'] ?? ''), true);

            foreach ((is_array($payload) ? ($payload['ids'] ?? []) : []) as $id) {
                $ids[] = (int) $id;
            }

            foreach ((is_array($payload) ? ($payload['added'] ?? []) : []) as $pair) {
                $added[] = $this->causeOf((string) ($pair[0] ?? ''), (int) ($pair[1] ?? 0));
            }
        }

        $source = match (true) {
            $row['kind'] === MoneyFlipSweep::ADD => null,
            $groupId !== null => MoneyAssumption::withoutGroupBinding($groupId, $row['sourceType'] === MoneyCause::DISTRIBUTOR ? MoneyCause::DISTRIBUTOR : MoneyCause::PROGRAM, $sourceId),
            $row['sourceType'] === MoneyCause::DISTRIBUTOR => MoneyAssumption::withoutDistributor($sourceId),
            default => MoneyAssumption::withoutProgram($sourceId),
        };

        return new MoneyFlipSweep(
            (int) $row['id'],
            match ($row['kind']) {
                MoneyFlipSweep::RELEASE => MoneyFlipSweep::RELEASE,
                MoneyFlipSweep::ADD => MoneyFlipSweep::ADD,
                default => MoneyFlipSweep::FLIP,
            },
            $source,
            $this->causeOf((string) $row['causeType'], (int) $row['causeId']),
            (int) $row['cursorId'],
            $this->fromUtc($row['openedAt']) ?? new DateTimeImmutable('@0'),
            (int) $row['attempts'],
            $this->fromUtc($row['nextAttemptAt'] ?? null),
            $this->fromUtc($row['deadAt'] ?? null),
            $ids,
            $added,
        );
    }
}
