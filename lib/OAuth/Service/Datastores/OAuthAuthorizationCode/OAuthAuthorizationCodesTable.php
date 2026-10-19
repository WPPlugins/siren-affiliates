<?php

namespace Siren\OAuth\Service\Datastores\OAuthAuthorizationCode;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateCreatedFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\PrimaryKeyFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Index;

class OAuthAuthorizationCodesTable extends Table
{
    public function getUnprefixedName(): string
    {
        return 'oauth_authorization_codes';
    }

    public function getAlias(): string
    {
        return 'oauth_authorization_codes';
    }

    public function getTableVersion(): string
    {
        return '1';
    }

    public function getColumns(): array
    {
        return [
            (new PrimaryKeyFactory())->toColumn(),
            new Column('codeHash', 'VARCHAR', [64], 'NOT NULL'),
            new Column('clientId', 'VARCHAR', [64], 'NOT NULL'),
            new Column('redirectUri', 'TEXT', null, 'NOT NULL'),
            new Column('scopes', 'TEXT', null, 'NOT NULL'),
            new Column('codeChallenge', 'VARCHAR', [128], 'NOT NULL'),
            new Column('codeChallengeMethod', 'VARCHAR', [10], 'NOT NULL', "DEFAULT 'S256'"),
            new Column('resourceUri', 'VARCHAR', [512]),
            new Column('expiresAt', 'DATETIME', null, 'NOT NULL'),
            new Column('used', 'TINYINT', [1], 'NOT NULL', "DEFAULT 0"),
            new Column('orgId', 'BIGINT', null, 'DEFAULT NULL'),
            (new DateCreatedFactory())->toColumn(),
        ];
    }

    public function getIndices(): array
    {
        return [
            new Index(['codeHash'], 'codeHashIndex', 'UNIQUE'),
            new Index(['clientId'], 'clientIdIndex', 'INDEX'),
            new Index(['expiresAt'], 'expiresAtIndex', 'INDEX'),
        ];
    }

    public function getSingularUnprefixedName(): string
    {
        return 'oauth_authorization_code';
    }
}
