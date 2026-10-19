<?php

namespace Siren\Obligations\Database\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastoreHandler;
use Siren\Obligations\Database\Service\Datastores\Obligation\ObligationDatabaseDatastoreHandler;
use Siren\Obligations\Database\Service\Listeners\RegisterObligationsExpectedTables;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;

/**
 * Obligations stored in its own tables: the Service half of its database
 * storage.
 */
final class Initializer implements HasClassDefinitions, HasListeners
{
    public function getClassDefinitions(): array
    {
        return [
            ObligationDatabaseDatastoreHandler::class => ObligationDatastoreHandler::class,
        ];
    }

    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        return [
            ExpectedTablesRequested::class => [
                RegisterObligationsExpectedTables::class,
            ],
        ];
    }
}
