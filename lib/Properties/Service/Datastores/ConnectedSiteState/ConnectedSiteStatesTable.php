<?php

namespace Siren\Properties\Service\Datastores\ConnectedSiteState;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateCreatedFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\PrimaryKeyFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Index;

/**
 * One row per connected site, keyed by its organization and Property.
 */
class ConnectedSiteStatesTable extends Table
{
    public function getUnprefixedName(): string
    {
        return 'connected_site_states';
    }

    public function getAlias(): string
    {
        return 'connected_site_states';
    }

    public function getTableVersion(): string
    {
        return '2';
    }

    public function getColumns(): array
    {
        return [
            (new PrimaryKeyFactory())->toColumn(),
            new Column('orgId', 'BIGINT', null, 'NOT NULL'),
            new Column('propertyId', 'BIGINT', null, 'NOT NULL'),
            new Column('forwarding', 'TINYINT', [1], 'DEFAULT NULL'),
            new Column('localDataDeletedAt', 'DATETIME', null, 'DEFAULT NULL'),
            new Column('cutOverAt', 'DATETIME', null, 'DEFAULT NULL'),
            new Column('reportedAt', 'DATETIME', null, 'DEFAULT NULL'),
            new Column('lastEventAt', 'DATETIME', null, 'DEFAULT NULL'),
            (new DateCreatedFactory())->toColumn(),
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
        return 'connected_site_state';
    }
}
