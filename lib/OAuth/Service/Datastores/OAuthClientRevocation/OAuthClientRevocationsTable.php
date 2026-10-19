<?php

namespace Siren\OAuth\Service\Datastores\OAuthClientRevocation;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateCreatedFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\PrimaryKeyFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Index;

/**
 * One row per OAuth client and organization the client was cut off from.
 */
class OAuthClientRevocationsTable extends Table
{
    public function getUnprefixedName(): string
    {
        return 'oauth_client_revocations';
    }

    public function getAlias(): string
    {
        return 'oauth_client_revocations';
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
            new Column('orgId', 'BIGINT', null, 'NOT NULL'),
            new Column('revokedAt', 'DATETIME', null, 'NOT NULL'),
            new Column('reauthorizedAt', 'DATETIME', null, 'DEFAULT NULL'),
            (new DateCreatedFactory())->toColumn(),
        ];
    }

    public function getIndices(): array
    {
        return [
            new Index(['clientId', 'orgId'], 'clientOrgIndex', 'UNIQUE'),
        ];
    }

    public function getSingularUnprefixedName(): string
    {
        return 'oauth_client_revocation';
    }
}
