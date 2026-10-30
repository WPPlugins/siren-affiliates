<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Models\Collaborator;

/**
 * An existing collaborator joined more: programs, distributors, or
 * collaborator groups on plans that have them.
 *
 * It fires once per collaborator per action, listing everything that action
 * gave them, from every path that adds: an edit of the collaborator, a bulk
 * action, the REST API, a recipe, an edit of a program, distributor or
 * group, a signup through another form, and the approval of their request
 * for more. A collaborator who is not active, or who becomes active in the
 * same action, does not raise it. What an applicant gets when they are
 * approved belongs to {@see CollaboratorAccountReady}.
 *
 * It carries the collaborator as they stand after the change, and the ids of
 * what they joined.
 *
 * @see \Siren\Collaborators\Core\Services\CollaboratorJoins Raises it.
 */
final class CollaboratorJoined implements Event
{
    /**
     * @param list<int> $programIds The programs the action added them to.
     * @param list<int> $distributorIds The distributors the action added them to.
     * @param list<int> $groupIds The collaborator groups the action added them to.
     */
    public function __construct(
        public readonly Collaborator $collaborator,
        public readonly array $programIds = [],
        public readonly array $distributorIds = [],
        public readonly array $groupIds = []
    ) {
    }

    public function getCollaboratorId(): int
    {
        return $this->collaborator->getId();
    }

    public static function getId(): string
    {
        return 'collaborator_joined';
    }
}
