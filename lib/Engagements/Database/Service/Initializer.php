<?php

namespace Siren\Engagements\Database\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastoreHandler;
use Siren\Engagements\Core\Interfaces\TriggerTypeColumn;
use Siren\Engagements\Database\Service\Datastores\Engagement\EngagementDatabaseDatastoreHandler;
use Siren\Engagements\Database\Service\Listeners\RegisterEngagementsExpectedTables;
use Siren\Engagements\Database\Service\Services\StoredTriggerTypeColumn;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;

/**
 * Engagements stored in its own tables: the Service half of its database
 * storage.
 */
final class Initializer implements HasClassDefinitions, HasListeners
{
    public function getClassDefinitions(): array
    {
        return [
            // Engagements
            EngagementDatabaseDatastoreHandler::class => EngagementDatastoreHandler::class,
            // Replaces the assumed column from Engagements' own initializer.
            StoredTriggerTypeColumn::class => TriggerTypeColumn::class,
        ];
    }

    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        return [
            ExpectedTablesRequested::class => [
                RegisterEngagementsExpectedTables::class,
            ],
        ];
    }
}
