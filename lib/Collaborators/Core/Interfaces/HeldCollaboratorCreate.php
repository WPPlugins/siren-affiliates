<?php

namespace Siren\Collaborators\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Collaborators\Core\Models\Collaborator;

/**
 * Decides whether a request to create a collaborator names someone the
 * caller may not act for, whose record is held for them instead.
 *
 * In Siren Cloud an affiliate has one collaborator across every store in the
 * organization. A connected store that creates someone the organization
 * already has, and the store doesn't, gets a record of its own, held until
 * the person confirms by email that it is them. The store never reaches the
 * existing collaborator. Every other caller, and every platform without
 * stores, creates a new collaborator and is refused an address already in
 * use, as before.
 *
 * @see \Siren\Collaborators\Rest\Service\CreateNewCollaborator
 */
interface HeldCollaboratorCreate
{
    /**
     * Whether the create is held rather than made.
     *
     * @throws DatastoreErrorException
     */
    public function holds(Request $request): bool;

    /**
     * Records the caller's held record and asks the person to confirm.
     *
     * @return Collaborator The held record, which the caller reads as theirs.
     * @throws DatastoreErrorException
     */
    public function hold(Request $request): Collaborator;
}
