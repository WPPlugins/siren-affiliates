<?php

namespace Siren\StoreRecords\Core\Models;

/**
 * Another record that may be the same thing as the one being checked, and
 * why: the signal that matched, such as `same_code`, and how strong it is.
 * A kind's {@see \Siren\StoreRecords\Core\Interfaces\StoreRecordKind::findMatchCandidates()}
 * returns these, and the suggestion service keeps one row for each pair.
 */
final class MatchCandidate
{
    /**
     * @param int $recordId The other record.
     * @param string $signal What matched, such as `same_code` or `same_sku`.
     * @param int $strength How strongly it suggests a match. Higher ranks first.
     */
    public function __construct(
        public readonly int $recordId,
        public readonly string $signal,
        public readonly int $strength
    ) {
    }
}
