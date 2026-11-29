<?php

namespace Siren\Collaborators\Core\Facades;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Database\Traits\WithModelAdapterFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyFacadeMethods;
use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;
use Siren\Collaborators\Core\Datastores\Collaborator\CollaboratorDatastore;
use Siren\Collaborators\Core\Interfaces\LeaveAnnouncer;
use Siren\Collaborators\Core\Models\MembershipCause;
use Siren\Collaborators\Core\Models\MembershipPlace;
use Siren\Collaborators\Core\Services\MembershipLedger;
use Siren\Collaborators\Core\Models\Adapters\CollaboratorAdapter;
use Siren\Collaborators\Core\Models\Collaborator;

/**
 * Facade for CollaboratorDatastore.
 *
 * Provides a public static interface to the Collaborator datastore for managing
 * collaborators (affiliates, partners, referrers, etc.).
 *
 * @method static CollaboratorDatastore getContainedInstance() Gets the underlying datastore instance
 * @method static void update(array $args) Updates a collaborator record
 * @method static void create(array $args) Creates a new collaborator record
 * @method static array getDataFromModel(Collaborator $model) Converts model to array
 * @method static Collaborator buildModelFromArray(array $data) Builds model from array
 * @method static Collaborator find(int $id) Gets collaborator by ID
 * @method static int countAndWhere(array $args) Counts records matching criteria
 * @method static Collaborator[] andWhere(array $args) Queries records matching criteria
 *
 * @package Siren\Collaborators\Core\Facades
 */
class Collaborators extends Facade
{
    use WithDatastoreFacadeMethods;
    use WithDatastorePrimaryKeyFacadeMethods;
    use WithModelAdapterFacadeMethods;
    use WithInstance;

    /**
     * Gets the specified collaborator by their email address.
     *
     * @param string $email
     * @return Collaborator
     * @throws RecordNotFoundException
     */
    public static function getByEmail(string $email): Collaborator
    {
        return static::instance()->getContainedInstance()->getByEmail($email);
    }

    /**
     * Gets the collaborator associated with a WordPress user ID.
     *
     * @param int $userId
     * @return Collaborator
     * @throws RecordNotFoundException
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException
     */
    public static function getCollaboratorFromUserId(int $userId): Collaborator
    {
        return static::instance()->getContainedInstance()->getCollaboratorFromUserId($userId);
    }

    /**
     * Gets the list of collaborators who are in the specified group.
     *
     * @param int $programId
     * @param int $limit
     * @param int $offset
     * @return Collaborator[]
     */
    public static function getCollaboratorsInProgram(int $programId, int $limit = 10, int $offset = 0): array
    {
        return static::instance()->getContainedInstance()->getCollaboratorsInProgram($programId, $limit, $offset);
    }

    /**
     * Adds the specified collaborator to the specified program.
     *
     * @param int $collaboratorId
     * @param int $programId
     * @return void
     * @throws DuplicateEntryException
     */
    public static function addCollaboratorToProgram(int $collaboratorId, int $programId): void
    {
        static::instance()->getContainedInstance()->addCollaboratorToProgram($collaboratorId, $programId);
    }

    /**
     * Removes the specified collaborator from the specified program.
     *
     * It goes through the membership ledger, as the hand route does, so
     * every hold on the row ends, and it announces the removal and the
     * leave. The code that calls it is not Siren's and names no member, so
     * the cause is unknown.
     *
     * @param int $collaboratorId
     * @param int $programId
     * @return void
     * @throws RecordNotFoundException When the program does not exist.
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException When a read or write fails.
     */
    public static function removeCollaboratorFromProgram(int $collaboratorId, int $programId): void
    {
        $facade = static::instance();
        $cause = MembershipCause::unknown();

        /** @var MembershipLedger $ledger */
        $ledger = $facade->getContainerInstance(MembershipLedger::class);
        /** @var LeaveAnnouncer $leaves */
        $leaves = $facade->getContainerInstance(LeaveAnnouncer::class);

        $change = $ledger->remove(MembershipPlace::program($programId), [$collaboratorId], $cause);
        $leaves->announceChanges([$change], $cause);
    }

    /** @inheritDoc */
    protected function getModelAdapterInstance(): string
    {
        return CollaboratorAdapter::class;
    }

    /** @inheritDoc */
    protected function abstractInstance(): string
    {
        return CollaboratorDatastore::class;
    }
}