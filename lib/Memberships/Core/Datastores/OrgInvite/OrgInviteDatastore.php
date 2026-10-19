<?php

namespace Siren\Memberships\Core\Datastores\OrgInvite;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Memberships\Core\Datastores\OrgInvite\Interfaces\OrgInviteDatastore as OrgInviteDatastoreInterface;
use Siren\Memberships\Core\Datastores\OrgInvite\Interfaces\OrgInviteDatastoreHandler;
use Siren\Memberships\Core\Models\OrgInvite;

class OrgInviteDatastore implements OrgInviteDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(OrgInviteDatastoreHandler $datastoreHandler)
    {
        $this->datastoreHandler = $datastoreHandler;
    }

    /**
     * @throws RecordNotFoundException|DatastoreErrorException
     */
    public function getByTokenHash(string $tokenHash): OrgInvite
    {
        /** @var OrgInvite $result */
        $result = $this->findBy('tokenHash', $tokenHash);

        return $result;
    }
}
