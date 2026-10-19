<?php

namespace Siren\Users\Service\Datastores\RevokedSession;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateCreatedFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\PrimaryKeyFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Index;

class RevokedSessionsTable extends Table
{
    /** @inheritDoc */
    public function getUnprefixedName(): string
    {
        return 'revoked_sessions';
    }

    /** @inheritDoc */
    public function getAlias(): string
    {
        return 'rvs';
    }

    /** @inheritDoc */
    public function getTableVersion(): string
    {
        return '1';
    }

    /** @inheritDoc */
    public function getColumns(): array
    {
        return [
            (new PrimaryKeyFactory())->toColumn(),
            new Column('jti', 'VARCHAR', [255], 'NOT NULL'),
            // Unix time the token expires on its own; rows are pruned past it.
            new Column('expiresAt', 'BIGINT', null, 'NOT NULL'),
            (new DateCreatedFactory())->toColumn(),
        ];
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        return [
            // Lookups are always by jti, and a jti is revoked at most once.
            new Index(['jti'], null, 'UNIQUE'),
            // The prune sweeps by expiry.
            new Index(['expiresAt'], 'expiresAtIndex', 'INDEX'),
        ];
    }

    /** @inheritDoc */
    public function getSingularUnprefixedName(): string
    {
        return 'revoked_session';
    }
}
