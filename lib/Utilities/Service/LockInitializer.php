<?php

namespace Siren\Utilities\Service;

use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Utilities\Core\Datastores\Lock\LockDatastore;
use Siren\Utilities\Core\Datastores\Lock\Interfaces\LockDatastore as LockDatastoreInterface;
use Siren\Utilities\Core\Datastores\Lock\Interfaces\LockDatastoreHandler;
use Siren\Utilities\Service\Datastores\Lock\LockDatabaseDatastoreHandler;

/**
 * Binds the lock datastore on every edition, Lite included.
 *
 * The code datastore takes a lock through {@see Services\LockService} each
 * time it writes a code, so every edition needs it. Store credit, which
 * Essentials and up ship, settles under the same locks. The core loader
 * composes this before Collaborators, whose code datastore asks for it.
 */
class LockInitializer implements HasClassDefinitions
{
    public function getClassDefinitions(): array
    {
        return [
            LockDatabaseDatastoreHandler::class => LockDatastoreHandler::class,
            LockDatastore::class => LockDatastoreInterface::class,
        ];
    }
}
