<?php

namespace Siren\StoreRecords\Core\Models;

use Siren\StoreRecords\Core\Interfaces\StoreIdentity;
use Siren\StoreRecords\Core\Interfaces\StoreRecord;

/**
 * What a split did: the identity that moved, the record it left, and the new
 * record it now belongs to.
 */
final class SplitResult
{
    /**
     * @param string $kind Such as `coupon`.
     * @param StoreIdentity $identity The identity, as it is after the split.
     * @param StoreRecord $from The record it left.
     * @param StoreRecord $into The new record.
     * @param int|null $actorId The user who split it, when known.
     */
    public function __construct(
        public readonly string $kind,
        public readonly StoreIdentity $identity,
        public readonly StoreRecord $from,
        public readonly StoreRecord $into,
        public readonly ?int $actorId = null
    ) {
    }
}
