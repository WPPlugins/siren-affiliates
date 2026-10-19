<?php

namespace Siren\Memberships\Core\Datastores\Membership\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

interface MembershipDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * Gets a membership by user ID and organization ID.
     *
     * @param int $userId
     * @param int $orgId
     * @return \Siren\Memberships\Core\Models\Membership
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException
     */
    public function getByUserAndOrg(int $userId, int $orgId): \Siren\Memberships\Core\Models\Membership;

    /**
     * Gets all memberships for a given user.
     *
     * @param int $userId
     * @return \Siren\Memberships\Core\Models\Membership[]
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException
     */
    public function getByUser(int $userId): array;

    /**
     * Gets all memberships belonging to a given organization.
     *
     * @param int $orgId
     * @return \Siren\Memberships\Core\Models\Membership[]
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException
     */
    public function getByOrg(int $orgId): array;
}
