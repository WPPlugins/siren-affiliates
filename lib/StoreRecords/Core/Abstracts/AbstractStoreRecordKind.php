<?php

namespace Siren\StoreRecords\Core\Abstracts;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\StoreRecords\Core\Interfaces\MergesStoreRecords;
use Siren\StoreRecords\Core\Interfaces\StoreIdentity;
use Siren\StoreRecords\Core\Interfaces\StoreRecord;
use Siren\StoreRecords\Core\Interfaces\StoreRecordKind;
use Siren\StoreRecords\Core\Models\MergeAnswers;
use Siren\StoreRecords\Core\Models\MergeResult;
use Siren\StoreRecords\Core\Models\SplitResult;
use Siren\StoreRecords\Core\Models\StoreFact;

/**
 * The defaults most kinds keep: any record may be joined and merged, a merge
 * asks nothing and moves nothing beyond identities, a split moves nothing
 * beyond the identity, and no kind event is announced.
 *
 * A kind extends this and overrides what differs. Coupons, for example, ask
 * which collaborator a merged coupon keeps, and move their uses.
 */
abstract class AbstractStoreRecordKind implements StoreRecordKind, MergesStoreRecords
{
    /** @inheritDoc */
    public function matchClauses(StoreFact $fact): array
    {
        return [];
    }

    public function matchesOnlyWithoutPlatformId(StoreFact $fact): bool
    {
        return false;
    }

    public function acceptsJoin(StoreRecord $record): bool
    {
        return true;
    }

    /** @inheritDoc */
    public function assertMergeable(StoreRecord $survivor, array $merged): void
    {
    }

    /** @inheritDoc */
    public function mergeConflicts(StoreRecord $survivor, array $merged): array
    {
        return [];
    }

    /** @inheritDoc */
    public function moveForMerge(StoreRecord $survivor, array $merged, MergeAnswers $answers): void
    {
    }

    public function moveForSplit(StoreIdentity $identity, StoreRecord $from, StoreRecord $into): void
    {
    }

    /**
     * By default what came through the pending identity moves as a merge
     * would move it, asking nothing.
     */
    public function absorbPending(StoreRecord $into, StoreRecord $from, StoreIdentity $pending, StoreIdentity $identity): void
    {
        $this->moveForMerge($into, [$from], new MergeAnswers());
    }

    public function mergedEvent(MergeResult $result): ?Event
    {
        return null;
    }

    public function splitEvent(SplitResult $result): ?Event
    {
        return null;
    }
}
