<?php

namespace Siren\Memberships\Service\Datastores\OrgInvite;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateCreatedFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\PrimaryKeyFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Index;

/**
 * Not tenant-scoped: an invite is redeemed BEFORE the invitee authenticates,
 * so the lookup is by token hash with no org context. The org it grants into
 * is carried as an ordinary column.
 */
class OrgInvitesTable extends Table
{
    /*
     * Lengths of the text columns that API fields are stored in. The column
     * definitions below and the request validations both read them, so the
     * limit the API enforces cannot drift from the column.
     */
    public const EMAIL_LENGTH = 255;

    /** @inheritDoc */
    public function getUnprefixedName(): string
    {
        return 'org_invites';
    }

    /** @inheritDoc */
    public function getAlias(): string
    {
        return 'ivt';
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
            new Column('orgId', 'BIGINT', [20], 'NOT NULL'),
            new Column('email', 'VARCHAR', [self::EMAIL_LENGTH], 'NOT NULL'),
            new Column('role', 'VARCHAR', [50], 'NOT NULL'),
            new Column('tokenHash', 'VARCHAR', [255], 'NOT NULL'),
            new Column('expiresAt', 'BIGINT', [20], 'NOT NULL'),
            new Column('usedAt', 'BIGINT', [20], 'NULL DEFAULT NULL'),
            (new DateCreatedFactory())->toColumn(),
        ];
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        return [
            new Index(['tokenHash'], 'tokenHashIndex', 'UNIQUE'),
            new Index(['orgId'], 'orgIdIndex', 'INDEX'),
        ];
    }

    /** @inheritDoc */
    public function getSingularUnprefixedName(): string
    {
        return 'org_invite';
    }
}
