<?php

namespace Siren\Programs\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Collaborators\Core\Interfaces\CollaboratorsProgramsDatastore;
use Siren\Collaborators\Core\Services\InvitedCollaboratorIds;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;

/**
 * How many collaborators are enrolled in a program directly, through their
 * own row in the collaborators_programs junction. This is the whole count on
 * tiers without collaborator groups.
 */
class DirectCollaboratorCount
{
    public function __construct(
        protected ProgramDatastore $programs,
        protected CollaboratorsProgramsDatastore $memberships,
        protected InvitedCollaboratorIds $invited
    ) {
    }

    /**
     * Someone only invited is in the program but is not a collaborator yet.
     *
     * @throws DatastoreErrorException
     */
    public function ofProgram(int $programId): int
    {
        $count = $this->programs->getCollaboratorCount($programId);
        $invited = $this->invited->all();

        if ($count === 0 || $invited === []) {
            return $count;
        }

        return max(0, $count - $this->memberships->countAndWhere([
            ['column' => 'programId', 'operator' => '=', 'value' => $programId],
            ['column' => 'collaboratorId', 'operator' => 'IN', 'value' => $invited],
        ]));
    }
}
