<?php

namespace Siren\Collaborators\Core\Models;

/**
 * What a collaborator belonged to at one moment: their status, programs,
 * distributors and collaborator groups, by id, and whether they were paid
 * money then (read from live records, never from the portal's marks).
 *
 * @see \Siren\Collaborators\Core\Services\CollaboratorJoins::snapshot()
 */
final class CollaboratorMemberships
{
    /**
     * @param list<int> $programIds
     * @param list<int> $distributorIds
     * @param list<int> $groupIds
     * @param bool|null $paidMoney Whether she was paid money, or null when it was not read.
     */
    public function __construct(
        public readonly int $collaboratorId,
        public readonly string $status,
        public readonly array $programIds = [],
        public readonly array $distributorIds = [],
        public readonly array $groupIds = [],
        public readonly ?bool $paidMoney = null
    ) {
    }
}
