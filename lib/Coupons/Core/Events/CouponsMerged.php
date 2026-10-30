<?php

namespace Siren\Coupons\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\StoreRecords\Core\Models\MergeResult;

/**
 * A merchant merged Siren coupons into one. The survivor now holds every
 * identity and use of the merged coupons, which point to it through
 * `mergedIntoId`. When the coupons were linked to different collaborators,
 * the result names who was kept, in the answer to `holderId`.
 */
final class CouponsMerged implements Event
{
    /**
     * @param list<int> $unlinkedHolderIds Collaborators no longer linked after the merge.
     */
    public function __construct(
        protected readonly MergeResult $result,
        protected readonly array $unlinkedHolderIds = []
    ) {
    }

    public function getResult(): MergeResult
    {
        return $this->result;
    }

    public function getSurvivorId(): int
    {
        return $this->result->survivor->getId();
    }

    /**
     * @return list<int>
     */
    public function getMergedIds(): array
    {
        return $this->result->mergedIds();
    }

    /**
     * @return list<int>
     */
    public function getUnlinkedHolderIds(): array
    {
        return $this->unlinkedHolderIds;
    }

    public static function getId(): string
    {
        return 'coupons_merged';
    }
}
