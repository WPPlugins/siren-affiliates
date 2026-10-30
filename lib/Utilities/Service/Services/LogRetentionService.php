<?php

namespace Siren\Utilities\Service\Services;

use DateTimeImmutable;
use DateTimeInterface;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Utilities\Core\Datastores\LogEntry\Interfaces\LogEntryDatastore;
use Siren\Utilities\Core\Models\LogEntry;
use Siren\Utilities\Core\Models\LogRetention;

/**
 * Removes the current tenant's log entries older than {@see LogRetention::DAYS}.
 *
 * A sweep removes at most {@see MAX_PER_SWEEP} entries, so a large backlog
 * is worked off over several daily sweeps.
 */
class LogRetentionService
{
    /** The most entries one sweep removes for one org. */
    public const MAX_PER_SWEEP = 20000;

    /** How many entries go in one delete. */
    private const BATCH = 1000;

    public function __construct(protected LogEntryDatastore $entries)
    {
    }

    /**
     * @return int How many entries were removed.
     * @throws DatastoreErrorException
     */
    public function sweep(?DateTimeInterface $now = null): int
    {
        $now = DateTimeImmutable::createFromInterface($now ?? new DateTimeImmutable());
        $before = $now->modify('-' . LogRetention::DAYS . ' days')->format('Y-m-d H:i:s');
        $removed = 0;

        while ($removed < self::MAX_PER_SWEEP) {
            /** @var list<LogEntry> $old */
            $old = $this->entries->andWhere([
                ['column' => 'dateCreated', 'operator' => '<', 'value' => $before],
            ], self::BATCH, null, 'id', 'ASC');

            if ($old === []) {
                break;
            }

            $ids = array_map(fn (LogEntry $entry): int => $entry->getId(), $old);
            // @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses)
            $this->entries->deleteWhere([['column' => 'id', 'operator' => 'IN', 'value' => $ids]]);
            $removed += count($ids);

            if (count($old) < self::BATCH) {
                break;
            }
        }

        return $removed;
    }
}
