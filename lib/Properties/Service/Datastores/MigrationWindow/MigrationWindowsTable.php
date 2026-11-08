<?php

namespace Siren\Properties\Service\Datastores\MigrationWindow;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\PrimaryKeyFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Index;

/**
 * One migration window per connected site, keyed by its organization and
 * Property.
 */
class MigrationWindowsTable extends Table
{
    public function getUnprefixedName(): string
    {
        return 'connected_site_migration_windows';
    }

    public function getAlias(): string
    {
        return 'connected_site_migration_windows';
    }

    public function getTableVersion(): string
    {
        return '1';
    }

    public function getColumns(): array
    {
        return [
            (new PrimaryKeyFactory())->toColumn(),
            new Column('orgId', 'BIGINT', null, 'NOT NULL'),
            new Column('propertyId', 'BIGINT', null, 'NOT NULL'),
            new Column('openedAt', 'DATETIME', null, 'NOT NULL'),
            new Column('closesAt', 'DATETIME', null, 'NOT NULL'),
            new Column('closedAt', 'DATETIME', null, 'DEFAULT NULL'),
            // What the merchant chose for each of the store's currencies whose
            // code the org already had, as JSON. NULL until they choose.
            new Column('currencyResolutions', 'TEXT', null, 'NULL'),
            // When the first batch of this window landed. NULL until one does,
            // and again each time an admin opens the window.
            new Column('importedAt', 'DATETIME', null, 'DEFAULT NULL'),
        ];
    }

    public function getIndices(): array
    {
        return [
            new Index(['orgId', 'propertyId'], 'orgPropertyIndex', 'UNIQUE'),
        ];
    }

    public function getSingularUnprefixedName(): string
    {
        return 'connected_site_migration_window';
    }
}
