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

    protected Datastore $datastoreHandler;

    public function __construct(MembershipDatastoreHandler $datastoreHandler)
    {
        $this->datastoreHandler = $datastoreHandler;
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
        return $this->datastoreHandler->getByUserAndOrg($userId, $orgId);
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
        return $this->datastoreHandler->getByUser($userId);
    }
}
