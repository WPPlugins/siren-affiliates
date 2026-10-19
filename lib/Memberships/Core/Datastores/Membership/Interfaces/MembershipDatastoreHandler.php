<?php

namespace Siren\Memberships\Core\Datastores\Membership\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Memberships\Core\Models\Membership;

interface MembershipDatastoreHandler extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * Gets a membership by user ID and site ID.
     *
     * @param int $userId
     * @param int $orgId
     * @return Membership
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException
     */
    public function getByUserAndOrg(int $userId, int $orgId): Membership;

    /**
     * Gets all memberships for a given user, bypassing tenant scoping.
     *
     * @param int $userId
     * @return Membership[]
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException
     */
    public function getByUser(int $userId): array;

    /**
     * Gets all memberships belonging to a given organization.
     *
     * @param int $orgId
     * @return Membership[]
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException
     */
    public function getByOrg(int $orgId): array;
}
