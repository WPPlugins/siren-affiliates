<?php

namespace Siren\Programs\Core\Models;

/**
 * What a pending applicant's open applications name: the programs,
 * distributors and collaborator groups approving her would add her to.
 */
final class AppliedRecords
{
    /**
     * @param list<int> $programIds
     * @param list<int> $distributorIds
     * @param list<int> $groupIds
     */
    public function __construct(
        public readonly array $programIds = [],
        public readonly array $distributorIds = [],
        public readonly array $groupIds = [],
    ) {
    }
}
