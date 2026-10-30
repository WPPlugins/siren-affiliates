<?php

namespace Siren\StoreRecords\Core\Interfaces;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\StoreRecords\Core\Exceptions\MergeRefusedException;
use Siren\StoreRecords\Core\Models\MergeAnswers;
use Siren\StoreRecords\Core\Models\MergeConflict;
use Siren\StoreRecords\Core\Models\MergeResult;
use Siren\StoreRecords\Core\Models\SplitResult;

/**
 * What one kind does when a merchant merges its records or splits one apart.
 *
 * The shared merge service ({@see \Siren\StoreRecords\Service\Services\StoreRecordMergeService})
 * checks access, moves identities, folds suggestions, sets `mergedIntoId`
 * and runs it all in one unit of work. Everything that differs by kind comes
 * through these hooks: what can't be merged, the questions the merchant has
 * to answer, the rows that move with a record, such as a coupon's uses or a
 * product's owners, and the kind's own `{Kinds}Merged` and
 * `{Kind}IdentitySplit` announcements.
 */
interface MergesStoreRecords
{
    /**
     * Refuses a merge these records can't take part in, such as a store
     * credit coupon.
     *
     * @param list<StoreRecord> $merged
     * @throws MergeRefusedException
     */
    public function assertMergeable(StoreRecord $survivor, array $merged): void;

    /**
     * The questions the merchant must answer before the merge runs, such as
     * which collaborator a coupon keeps when the records are linked to
     * different ones. Empty when there is nothing to ask.
     *
     * @param list<StoreRecord> $merged
     * @return list<MergeConflict>
     */
    public function mergeConflicts(StoreRecord $survivor, array $merged): array;

    /**
     * Moves what belongs to the merged records onto the survivor, such as
     * uses, owners or collaborator links, and applies the merchant's
     * answers. It runs inside the merge's unit of work, after the identities
     * moved and before the records are marked merged.
     *
     * @param list<StoreRecord> $merged
     */
    public function moveForMerge(StoreRecord $survivor, array $merged, MergeAnswers $answers): void;

    /**
     * Moves what came through an identity Siren learned without the store's
     * id onto the record of the store's own identity, which it turned out to
     * be, such as a coupon use a sale recorded before the store reported the
     * coupon's new code. The pending identity is removed afterwards.
     *
     * @param StoreIdentity $pending The identity Siren learned without the store's id.
     * @param StoreIdentity $identity The store's own identity it turned out to be.
     */
    public function absorbPending(StoreRecord $into, StoreRecord $from, StoreIdentity $pending, StoreIdentity $identity): void;

    /**
     * The new record's columns when an identity is split off its record.
     *
     * @return array<string, mixed>
     */
    public function splitRecordValues(StoreIdentity $identity, StoreRecord $from): array;

    /**
     * Moves what came through the identity onto the new record, such as the
     * coupon uses the identity named. It runs inside the split's unit of
     * work, after the identity moved.
     */
    public function moveForSplit(StoreIdentity $identity, StoreRecord $from, StoreRecord $into): void;

    /**
     * The kind's announcement of a merge, such as `CouponsMerged`, or null.
     */
    public function mergedEvent(MergeResult $result): ?Event;

    /**
     * The kind's announcement of a split, such as `CouponIdentitySplit`, or null.
     */
    public function splitEvent(SplitResult $result): ?Event;
}
