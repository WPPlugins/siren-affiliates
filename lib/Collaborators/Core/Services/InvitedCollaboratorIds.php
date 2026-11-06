<?php

namespace Siren\Collaborators\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;

/**
 * The IDs of everyone in the organization who was invited and has not
 * accepted, so a count of a program's, distributor's or group's members can
 * leave them out. An invitation puts them in what it names before they are
 * collaborators, and they are only a few at a time.
 */
class InvitedCollaboratorIds
{
    public function __construct(protected CollaboratorDatastore $collaborators)
    {
    }

    /**
     * @return list<int>
     * @throws DatastoreErrorException
     */
    public function all(): array
    {
        /** @var list<Collaborator> $invited */
        $invited = $this->collaborators->andWhere([
            ['column' => 'status', 'operator' => '=', 'value' => Collaborator::INVITED],
        ]);

        return array_map(static fn(Collaborator $collaborator): int => $collaborator->getId(), $invited);
    }
}
