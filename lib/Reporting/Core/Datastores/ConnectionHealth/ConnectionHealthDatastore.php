<?php

namespace Siren\Reporting\Core\Datastores\ConnectionHealth;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Reporting\Core\Datastores\ConnectionHealth\Interfaces\ConnectionHealthDatastoreHandler;
use Siren\Reporting\Core\Interfaces\ConnectionHealthDatastore as ConnectionHealthDatastoreInterface;

/**
 * The connection health records.
 *
 * @see ConnectionHealthDatastoreHandler
 */
class ConnectionHealthDatastore implements ConnectionHealthDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(protected ConnectionHealthDatastoreHandler $handler)
    {
        $this->datastoreHandler = $handler;
    }

    /** @inheritDoc */
    public function claimBreak(int $id, int $since): bool
    {
        return $this->handler->claimBreak($id, $since);
    }
}
