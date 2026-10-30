<?php

namespace Siren\Programs\Database\Service\Datastores\ReleasedProgramGroups;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\PrimaryKeyFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Index;

/**
 * The program groups table, by name, for an edition that doesn't ship
 * program groups.
 *
 * Released Lite builds up to 3.4.2 ran program groups, so a store keeps this
 * table and its rows. Lite only reads it, to tell the admin which programs
 * shared a group. It never creates it or writes to it.
 *
 * @see \Siren\ProgramGroups\Database\Service\Datastores\ProgramGroup\ProgramGroupsTable
 */
class ReleasedProgramGroupsTable extends Table
{
    public function getUnprefixedName(): string
    {
        return 'program_groups';
    }

    public function getSingularUnprefixedName(): string
    {
        return 'program_group';
    }

    public function getAlias(): string
    {
        return 'pggrp';
    }

    public function getTableVersion(): string
    {
        return '3';
    }

    public function getColumns(): array
    {
        return [
            (new PrimaryKeyFactory())->toColumn(),
            new Column('name', 'VARCHAR', [255], 'NOT NULL'),
        ];
    }

    public function getIndices(): array
    {
        return [
            new Index(['id'], null, 'PRIMARY KEY'),
        ];
    }
}
