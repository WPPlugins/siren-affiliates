<?php

namespace Siren\RuleTriggers\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerRecordReader;

/**
 * A record reader over one datastore, for a module whose record type is a
 * plain table of the org's records: collaborator groups, application forms,
 * the org's own event types.
 *
 * Contract: {@see unknown()} reads the ids in one `findMultiple()`
 * and gives back, in the order given, each id the datastore didn't return.
 * The datastore is tenant scoped, so another org's id comes back as unknown
 * (KB 589, D3). No ids, no read.
 */
class DatastoreRuleTriggerRecordReader implements RuleTriggerRecordReader
{
    public function __construct(protected readonly string $recordType, protected readonly DatastoreHasPrimaryKey $records)
    {
    }

    public function getRecordType(): string
    {
        return $this->recordType;
    }

    /** @inheritDoc */
    public function unknown(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $known = [];

        foreach ($this->records->findMultiple($ids) as $record) {
            $known[$record->getId()] = true;
        }

        return array_values(array_filter($ids, static fn(int $id): bool => !isset($known[$id])));
    }
}
