<?php

namespace Siren\Collaborators\Service\Middlewares;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;

/**
 * Refuses a request that would credit or pay someone who was invited and
 * has not accepted. They are not a collaborator yet, so nothing is owed to
 * them. The engine never credits them, since they have no referral code,
 * and this keeps a merchant's own credit off them too.
 *
 * A missing collaborator is left to the route's own check.
 */
class RefuseInvitedCollaborator implements Middleware
{
    public function __construct(
        protected CollaboratorDatastore $collaborators,
        protected string $param = 'collaboratorId'
    ) {
    }

    /**
     * @throws RestException
     */
    public function process(Request $request): void
    {
        $id = $request->getParam($this->param);

        if (!is_numeric($id) || (int) $id <= 0) {
            return;
        }

        try {
            $collaborator = $this->collaborators->find((int) $id);
        } catch (RecordNotFoundException|DatastoreErrorException $e) {
            return;
        }

        if ($collaborator instanceof Collaborator && $collaborator->getStatus() === Collaborator::INVITED) {
            throw new RestException('This person was invited and has not accepted yet, so they cannot be credited.', [], 422);
        }
    }
}
