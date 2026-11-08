<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Tasks\MySql\Idempotency;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateCreatedFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\PrimaryKeyFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Index;

class TaskIdempotencyTable extends Table
{
    /** @inheritdoc */
    public function getUnprefixedName(): string
    {
        return 'task_idempotency';
    }

    /** @inheritDoc */
    public function getAlias(): string
    {
        return 'task_idempotency';
    }

    public function getTableVersion(): string
    {
        return '1';
    }

    /** @inheritDoc */
    public function getColumns(): array
    {
        return [
            (new PrimaryKeyFactory())->toColumn(),
            new Column('keyHash', 'CHAR', [64], 'NOT NULL'),
            new Column('lockedUntil', 'DATETIME'),
            new Column('doneUntil', 'DATETIME'),
            (new DateCreatedFactory())->toColumn()
        ];
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        return [
            new Index(['keyHash'], 'keyHashUnique', 'UNIQUE'),
        ];
    }

    public function getSingularUnprefixedName(): string
    {
        return 'task_idempotency_key';
    }
}
