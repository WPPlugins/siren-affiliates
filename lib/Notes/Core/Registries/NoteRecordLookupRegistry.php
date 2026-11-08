<?php

namespace Siren\Notes\Core\Registries;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;

/**
 * For each record type a handwritten note can name, the datastore that says
 * whether a record exists in the caller's organization.
 *
 * A datastore here is tenant scoped, so a record of another organization
 * reads as missing.
 */
class NoteRecordLookupRegistry
{
    /** @var array<string, DatastoreHasPrimaryKey> */
    protected array $lookups = [];

    public function set(string $sourceType, DatastoreHasPrimaryKey $datastore): void
    {
        $this->lookups[$sourceType] = $datastore;
    }

    public function get(string $sourceType): ?DatastoreHasPrimaryKey
    {
        return $this->lookups[$sourceType] ?? null;
    }

    /** @return list<string> */
    public function types(): array
    {
        return array_keys($this->lookups);
    }
}
