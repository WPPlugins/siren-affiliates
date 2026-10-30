<?php

namespace Siren\Programs\Database\Service\Datastores\ReleasedProgramGroups;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Index;

/**
 * The table that put each program in a program group, by name, for an
 * edition that doesn't ship program groups. Read only, like
 * {@see ReleasedProgramGroupsTable}.
 *
 * @see \Siren\ProgramGroups\Database\Service\Datastores\ProgramsProgramGroups\ProgramsProgramGroupsTable
 */
class ReleasedProgramsProgramGroupsTable extends Table
{
    public function getUnprefixedName(): string
    {
        return 'programs_program_groups';
    }

    public function getSingularUnprefixedName(): string
    {
        return 'program_program_group';
    }

    public function getAlias(): string
    {
        return 'pgmpggrp';
    }

    public function getTableVersion(): string
    {
        return '3';
    }

    public function getColumns(): array
    {
        return [
            new Column('programId', 'BIGINT', null, 'NOT NULL'),
            new Column('groupId', 'BIGINT', null, 'NOT NULL'),
        ];
    }

    public function getIndices(): array
    {
        return [
            new Index(['programId'], 'programIdIndex', 'PRIMARY KEY'),
        ];
    }

    public function getFieldsForIdentity(): array
    {
        return ['programId'];
    }
}
