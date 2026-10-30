<?php

namespace Siren\Collaborators\Core\Models;

/**
 * What a collaborator belonged to at one moment: their status, programs,
 * distributors and collaborator groups, by id.
 *
 * @see \Siren\Collaborators\Core\Services\CollaboratorJoins::snapshot()
 */
final class CollaboratorMemberships
{
    /**
     * @param list<int> $programIds
     * @param list<int> $distributorIds
     * @param list<int> $groupIds
     */
    public function __construct(
        public readonly int $collaboratorId,
        public readonly string $status,
        public readonly array $programIds = [],
        public readonly array $distributorIds = [],
        public readonly array $groupIds = []
    ) {
    }
}
