<?php

namespace Siren\Collaborators\Core\Datastores\Collaborator\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

interface CollaboratorDatastoreHandler extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * Every org holding a collaborator row for this email, ACROSS tenants.
     *
     * This is the one-time claim lookup for the collaborator account
     * spine: a person signs in with their Siren identity, and their
     * pre-created collaborator rows across every org attach to it. The
     * email is a lookup attribute here, never a durable key — from the
     * claim onward, the user↔collaborator mapping is the key.
     *
     * @param string $email
     * @return array<int, int> orgId => collaborator id.
     * @throws DatastoreErrorException
     */
    public function getOrgIdsWithCollaboratorEmail(string $email): array;
}
