<?php

namespace Siren\RuleTriggers\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Which of the org's own records a trigger setting may name. A `records` or
 * `products` setting that names a record the org doesn't have would match
 * nothing, or another org's record, and say nothing about it.
 *
 * Every consumer checks settings through
 * {@see \Siren\RuleTriggers\Core\Services\RuleTriggerArgs}, which asks this.
 */
interface RuleTriggerRecords
{
    /**
     * Whether this build looks up records of the type. False for a type an
     * edition leaves out, such as `distributor` on Lite or `property` on
     * WordPress, so the settings check can say the setting isn't available
     * here rather than blame the merchant's ids.
     */
    public function supports(string $recordType): bool;

    /**
     * The ids that are not one of the org's records of the type, in the
     * order given. A type this build can't look up gives every id back, so
     * an id is never stored unchecked.
     *
     * @param string $recordType Such as `program`, `distributor`, `property` or `product`.
     * @param list<int> $ids
     * @return list<int>
     * @throws DatastoreErrorException
     */
    public function unknown(string $recordType, array $ids): array;
}
