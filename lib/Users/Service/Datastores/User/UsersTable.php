<?php

namespace Siren\Users\Service\Datastores\User;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateCreatedFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateModifiedFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\PrimaryKeyFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Index;

class UsersTable extends Table
{
    /** Length of a text column. Request validations read it from here. */
    public const EMAIL_LENGTH = 255;

    /** @inheritDoc */
    public function getUnprefixedName(): string
    {
        return 'users';
    }

    /** @inheritDoc */
    public function getAlias(): string
    {
        return 'usr';
    }

    /** @inheritDoc */
    public function getTableVersion(): string
    {
        return '2';
    }

    /** @inheritDoc */
    public function getColumns(): array
    {
        return [
            (new PrimaryKeyFactory())->toColumn(),
            new Column('email', 'VARCHAR', [self::EMAIL_LENGTH], 'NOT NULL'),
            new Column('passwordHash', 'VARCHAR', [255], 'NOT NULL'),
            new Column('status', 'VARCHAR', [50], 'NOT NULL'),
            (new DateCreatedFactory())->toColumn(),
            (new DateModifiedFactory())->toColumn(),
        ];
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        return [
            new Index(['email'], null, 'UNIQUE'),
        ];
    }

    /** @inheritDoc */
    public function getSingularUnprefixedName(): string
    {
        return 'user';
    }
}
