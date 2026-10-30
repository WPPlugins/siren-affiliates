<?php

namespace Siren\StoreRecords\Core\Interfaces;

/**
 * The kinds of store records this build keeps.
 */
interface StoreRecordKinds
{
    /**
     * The kind registered under this name, or null.
     */
    public function get(string $kind): ?StoreRecordKind;

    /**
     * Every registered kind, keyed by its name.
     *
     * @return array<string, StoreRecordKind>
     */
    public function all(): array;
}
