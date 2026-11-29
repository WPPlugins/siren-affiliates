<?php

namespace Siren\Collaborators\Core\Datastores\Collaborator\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Collaborators\Core\Exceptions\CollaboratorDeletionRefusedException;
use Siren\Collaborators\Core\Models\Collaborator;

/**
 * @method Collaborator create(array $args)
 */
interface CollaboratorDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * Gets the specified collaborator by their email address.
     *
     * @param string $email
     * @return Collaborator
     * @throws RecordNotFoundException
     */
    public function getByEmail(string $email): Collaborator;

    /**
     * Gets all the collaborators in a specific group.
     *
     * @param int $programId
     * @param int $limit
     * @param int $offset
     * @return Collaborator[]
     */
    public function getCollaboratorsInProgram(int $programId, int $limit = 10, int $offset = 0): array;

    /**
     * Adds the specified collaborator to the specified group.
     *
     * @param int $collaboratorId
     * @param int $programId
     * @return void
     * @throws DuplicateEntryException
     */
    public function addCollaboratorToProgram(int $collaboratorId, int $programId): void;

    /**
     * Removes the specified collaborator from the specified group.
     *
     * @param int $collaboratorId
     * @param int $programId
     * @return void
     */
    public function removeCollaboratorFromProgram(int $collaboratorId, int $programId): void;

    /**
     * The collaborator a platform user is linked to.
     *
     * @param int $userId The user's id on the platform that names it.
     * @param string $userType The mapping type the id is linked under. The
     *        default, `user`, is the platform's own user. A user a connected
     *        site forwarded is `wordpress_user@property:<id>`, see
     *        {@see \Siren\EventForwarding\Core\Services\ForwardedBinding::userType()}.
     *        Only that exact type is looked up, so a site's user matches only
     *        its own Property's links.
     * @return mixed
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    public function getCollaboratorFromUserId(int $userId, string $userType = 'user');

    /**
     * Every org holding a collaborator row for this email, ACROSS tenants.
     *
     * Used only to link an address the person has proved they control:
     * email is a lookup attribute here, never a durable key. From the link
     * onward, the user-to-collaborator mapping is the key. The match is
     * exact apart from letter case and surrounding spaces. Accented or
     * full-width look-alikes of the address never match.
     *
     * @param string $email
     * @return array<int, int> orgId => collaborator id.
     * @throws DatastoreErrorException
     */
    public function getOrgIdsWithCollaboratorEmail(string $email): array;

    /**
     * The ids of the collaborators that match, in order, inside the same
     * scope as a list read, with no record built or cached for any of them.
     *
     * @param array<int, mixed> $conditions The condition groups a `where()` takes.
     * @param string|null $orderBy The column to order by.
     * @param string $order ASC or DESC.
     * @return list<int>
     * @throws DatastoreErrorException
     */
    public function idsWhere(array $conditions, ?string $orderBy = null, string $order = 'ASC'): array;

    /**
     * Deletes the collaborator, after asking whether anything is still owed
     * to them, such as an unpaid payout. Redeclared from
     * {@see DatastoreHasPrimaryKey::delete()} so callers see the refusal (fix S15-F9).
     *
     * @param int $id The collaborator ID to delete.
     * @return void
     * @throws CollaboratorDeletionRefusedException When something owed to the collaborator must be settled first.
     * @throws DatastoreErrorException
     */
    public function delete($id): void;
}
