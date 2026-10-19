<?php

namespace Siren\Opportunities\Database\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastoreHandler;
use Siren\Opportunities\Database\Service\Datastores\Opportunity\OpportunityDatabaseDatastoreHandler;
use Siren\Opportunities\Database\Service\Listeners\RegisterOpportunitiesExpectedTables;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;

/**
 * Opportunities stored in its own tables: the Service half of its database
 * storage.
 */
final class Initializer implements HasClassDefinitions, HasListeners
{
    public function getClassDefinitions(): array
    {
        return [
            OpportunityDatabaseDatastoreHandler::class => OpportunityDatastoreHandler::class,
        ];
    }

    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        return [
            ExpectedTablesRequested::class => [
                RegisterOpportunitiesExpectedTables::class,
            ],
        ];
    }
}
