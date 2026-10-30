<?php

namespace Siren\StoreRecords\Core\Models;

use Siren\StoreRecords\Core\Interfaces\StoreRecord;

/**
 * What a merge did: the record that survived, the records merged into it as
 * they were before the merge, the questions it asked and the merchant's
 * answers, and who merged.
 */
final class MergeResult
{
    /**
     * @param string $kind Such as `coupon`.
     * @param StoreRecord $survivor The surviving record, as it is after the merge.
     * @param StoreRecord $survivorBefore The surviving record, as it was before.
     * @param list<StoreRecord> $merged The merged records, as they were before.
     * @param list<MergeConflict> $conflicts The questions the merge asked.
     * @param int|null $actorId The user who merged, when known.
     */
    public function __construct(
        public readonly string $kind,
        public readonly StoreRecord $survivor,
        public readonly StoreRecord $survivorBefore,
        public readonly array $merged,
        public readonly array $conflicts,
        public readonly MergeAnswers $answers,
        public readonly ?int $actorId = null
    ) {
    }

    /**
     * @return list<int>
     */
    public function mergedIds(): array
    {
        return array_map(fn (StoreRecord $record) => $record->getId(), $this->merged);
    }
}
