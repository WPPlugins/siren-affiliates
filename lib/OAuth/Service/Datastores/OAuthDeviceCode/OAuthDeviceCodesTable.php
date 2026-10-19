<?php

namespace Siren\OAuth\Service\Datastores\OAuthDeviceCode;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateCreatedFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\PrimaryKeyFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Index;

class OAuthDeviceCodesTable extends Table
{
    public function getUnprefixedName(): string { return 'oauth_device_codes'; }
    public function getAlias(): string { return 'oauth_device_codes'; }
    public function getTableVersion(): string { return '1'; }

    public function getColumns(): array
    {
        return [
            (new PrimaryKeyFactory())->toColumn(),
            new Column('deviceCodeHash', 'VARCHAR', [64], 'NOT NULL'),
            new Column('userCode', 'VARCHAR', [10], 'NOT NULL'),
            new Column('clientId', 'VARCHAR', [64], 'NOT NULL'),
            new Column('scopes', 'TEXT', null, 'NOT NULL'),
            new Column('expiresAt', 'DATETIME', null, 'NOT NULL'),
            new Column('pollingInterval', 'INT', [11], 'NOT NULL', 'DEFAULT 5'),
            new Column('status', 'VARCHAR', [20], 'NOT NULL', "DEFAULT 'pending'"),
            (new DateCreatedFactory())->toColumn(),
        ];
    }

    public function getIndices(): array
    {
        return [
            new Index(['deviceCodeHash'], 'deviceCodeHashIndex', 'UNIQUE'),
            new Index(['userCode'], 'userCodeIndex', 'INDEX'),
            new Index(['expiresAt'], 'expiresAtIndex', 'INDEX'),
        ];
    }

    public function getSingularUnprefixedName(): string { return 'oauth_device_code'; }
}
