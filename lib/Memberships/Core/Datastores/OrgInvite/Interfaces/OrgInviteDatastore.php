<?php

namespace Siren\Memberships\Core\Datastores\OrgInvite\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Memberships\Core\Models\OrgInvite;

interface OrgInviteDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * Resolves a pending invite by the SHA-256 hash of its raw token.
     *
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    public function getByTokenHash(string $tokenHash): OrgInvite;
}
