<?php

namespace Siren\RuleTriggers\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Looks up one record type for trigger settings, such as Plus's
 * `collaborator_group` or Cloud's `form`. The module that owns the records
 * registers one through
 * {@see \Siren\RuleTriggers\Core\Events\RuleTriggerRecordReadersInitiated},
 * so any number of modules can add a type.
 *
 * It reads through the org's own tenant-scoped datastore, so another org's
 * id is unknown.
 */
interface RuleTriggerRecordReader
{
    /** The record type it answers for, such as `collaborator_group`. */
    public function getRecordType(): string;

    /**
     * The ids that are not one of the org's records of this type, in the
     * order given.
     *
     * @param list<int> $ids
     * @return list<int>
     * @throws DatastoreErrorException
     */
    public function unknown(array $ids): array;
}
