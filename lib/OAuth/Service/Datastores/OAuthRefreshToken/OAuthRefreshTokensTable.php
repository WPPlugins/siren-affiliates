<?php

namespace Siren\OAuth\Service\Datastores\OAuthRefreshToken;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateCreatedFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\PrimaryKeyFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Index;

class OAuthRefreshTokensTable extends Table
{
    public function getUnprefixedName(): string
    {
        return 'oauth_refresh_tokens';
    }

    public function getAlias(): string
    {
        return 'oauth_refresh_tokens';
    }

    public function getTableVersion(): string
    {
        return '1';
    }

    /**
     * The org's live tokens are listed by org and revoked state, for the
     * Connected sites screen and an admin's disconnect.
     */
    public const ORG_REVOKED_INDEX = 'orgRevokedIndex';

    /**
     * A family's tokens are found by its id when a reused refresh token
     * revokes the whole family.
     */
    public const FAMILY_INDEX = 'familyIndex';

    /**
     * A token rotates to one next token only. Two requests that rotate the
     * same token at once can't both write one, whatever each works out.
     */
    public const PARENT_INDEX = 'parentIndex';

    public function getColumns(): array
    {
        return [
            (new PrimaryKeyFactory())->toColumn(),
            new Column('tokenHash', 'VARCHAR', [64], 'NOT NULL'),
            new Column('clientId', 'VARCHAR', [64], 'NOT NULL'),
            new Column('scopes', 'TEXT', null, 'NOT NULL'),
            new Column('resourceUri', 'VARCHAR', [512]),
            new Column('expiresAt', 'DATETIME', null, 'NOT NULL'),
            new Column('revoked', 'TINYINT', [1], 'NOT NULL', "DEFAULT 0"),
            new Column('orgId', 'BIGINT', null, 'DEFAULT NULL'),
            new Column('familyId', 'VARCHAR', [64], 'DEFAULT NULL'),
            new Column('rotatedAt', 'DATETIME', null, 'DEFAULT NULL'),
            new Column('parentId', 'BIGINT', null, 'DEFAULT NULL'),
            new Column('reissuedAt', 'DATETIME', null, 'DEFAULT NULL'),
            new Column('attemptHash', 'VARCHAR', [64], 'DEFAULT NULL'),
            (new DateCreatedFactory())->toColumn(),
        ];
    }

    public function getIndices(): array
    {
        return [
            new Index(['tokenHash'], 'tokenHashIndex', 'UNIQUE'),
            new Index(['clientId'], 'clientIdIndex', 'INDEX'),
            new Index(['expiresAt'], 'expiresAtIndex', 'INDEX'),
            new Index(['orgId', 'revoked'], self::ORG_REVOKED_INDEX, 'INDEX'),
            new Index(['familyId'], self::FAMILY_INDEX, 'INDEX'),
            new Index(['parentId'], self::PARENT_INDEX, 'UNIQUE'),
        ];
    }

    public function getSingularUnprefixedName(): string
    {
        return 'oauth_refresh_token';
    }
}
