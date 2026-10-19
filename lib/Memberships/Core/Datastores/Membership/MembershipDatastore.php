<?php

namespace Siren\Memberships\Core\Datastores\Membership;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Memberships\Core\Datastores\Membership\Interfaces\MembershipDatastore as MembershipDatastoreInterface;
use Siren\Memberships\Core\Datastores\Membership\Interfaces\MembershipDatastoreHandler;
use Siren\Memberships\Core\Models\Membership;

class MembershipDatastore implements MembershipDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    /**
     * The decorator traits declare this property as {@see Datastore}, so it
     * must stay that type — narrowing it re-declares the property with an
     * incompatible signature and PHP fatals at trait composition time.
     */
    protected Datastore $datastoreHandler;

    /**
     * A typed alias for the same handler instance, used by this class's own
     * membership-specific queries so they resolve against the richer handler
     * interface without narrowing the trait-owned property above.
     */
    protected MembershipDatastoreHandler $handler;

    public function __construct(MembershipDatastoreHandler $datastoreHandler)
    {
        $this->datastoreHandler = $datastoreHandler;
        $this->handler = $datastoreHandler;
    }

    /**
     * Gets a membership by user ID and site ID.
     *
     * @param int $userId
     * @param int $orgId
     * @return Membership
     * @throws RecordNotFoundException|DatastoreErrorException
     */
    public function getByUserAndOrg(int $userId, int $orgId): Membership
    {
        return $this->handler->getByUserAndOrg($userId, $orgId);
    }

    /**
     * Gets all memberships for a given user, bypassing tenant scoping.
     *
     * @param int $userId
     * @return Membership[]
     * @throws DatastoreErrorException
     *
     * @see \Siren\Memberships\Service\Datastores\Membership\MembershipDatabaseDatastoreHandler::getByUser
     */
    public function getByUser(int $userId): array
    {
        return $this->handler->getByUser($userId);
    }

    /**
     * Gets all memberships belonging to a given organization.
     *
     * @param int $orgId
     * @return Membership[]
     * @throws DatastoreErrorException
     *
     * @see \Siren\Memberships\Service\Datastores\Membership\MembershipDatabaseDatastoreHandler::getByOrg
     */
    public function getByOrg(int $orgId): array
    {
        return $this->handler->getByOrg($orgId);
    }
}
