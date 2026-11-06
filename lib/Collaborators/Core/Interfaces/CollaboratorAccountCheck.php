<?php

namespace Siren\Collaborators\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Whether a collaborator already has an account they sign in with, so Siren
 * doesn't email them a link to set up another.
 *
 * Each platform keeps accounts its own way. Siren Cloud binds a check that
 * reads its account links. Where nothing is bound, nobody counts as having
 * one, which is right wherever invitation emails are not sent.
 */
interface CollaboratorAccountCheck
{
    /**
     * @throws DatastoreErrorException
     */
    public function hasAccount(int $collaboratorId): bool;
}
