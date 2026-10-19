<?php

namespace Siren\OAuth\Service\Datastores\OAuthClient;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateCreatedFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\PrimaryKeyFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Index;

class OAuthClientsTable extends Table
{
    public function getUnprefixedName(): string
    {
        return 'oauth_clients';
    }

    public function getAlias(): string
    {
        return 'oauth_clients';
    }

    public function getTableVersion(): string
    {
        return '1';
    }

    public function getColumns(): array
    {
        return [
            (new PrimaryKeyFactory())->toColumn(),
            new Column('clientId', 'VARCHAR', [64], 'NOT NULL'),
            new Column('clientSecretHash', 'VARCHAR', [64]),
            new Column('clientName', 'VARCHAR', [255], 'NOT NULL'),
            new Column('redirectUris', 'TEXT', null, 'NOT NULL'),
            new Column('grantTypes', 'TEXT', null, 'NOT NULL'),
            new Column('tokenEndpointAuthMethod', 'VARCHAR', [50], 'NOT NULL', "DEFAULT 'none'"),
            new Column('scopes', 'TEXT', null, 'NOT NULL'),
            new Column('status', 'VARCHAR', [20], 'NOT NULL', "DEFAULT 'active'"),
            new Column('trusted', 'TINYINT', [1], 'NOT NULL', 'DEFAULT 0'),
            new Column('dateUpdated', 'DATETIME'),
            (new DateCreatedFactory())->toColumn(),
        ];
    }

    public function getIndices(): array
    {
        return [
            new Index(['clientId'], 'clientIdIndex', 'UNIQUE'),
            new Index(['status'], 'statusIndex', 'INDEX'),
        ];
    }

    public function getSingularUnprefixedName(): string
    {
        return 'oauth_client';
    }
}
