<?php

namespace Siren\Conversions\Database\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Update\Interfaces\HasUpdates;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastoreHandler;
use Siren\Conversions\Database\Service\Datastores\Conversion\ConversionDatabaseDatastoreHandler;
use Siren\Conversions\Database\Service\Listeners\RegisterConversionsExpectedTables;
use Siren\Conversions\Database\Service\UpgradeRoutines\AddWonZeroRewardToConversions;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;

/**
 * Conversions stored in the conversions table.
 *
 * The table itself is created by {@see Installer}, which runs at install
 * time rather than on every boot.
 */
final class Initializer implements HasClassDefinitions, HasListeners, HasUpdates
{
    public function getClassDefinitions(): array
    {
        return [
            ConversionDatabaseDatastoreHandler::class => ConversionDatastoreHandler::class,
        ];
    }

    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        return [
            ExpectedTablesRequested::class => [
                RegisterConversionsExpectedTables::class,
            ],
        ];
    }

    public function getRoutines(): array
    {
        return [
            AddWonZeroRewardToConversions::class,
        ];
    }
}
