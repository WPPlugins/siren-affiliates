<?php

namespace Siren\Organizations\Service\Datastores\Org;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateCreatedFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateModifiedFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\PrimaryKeyFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Index;

class OrgsTable extends Table
{
    public function getUnprefixedName(): string
    {
        return 'orgs';
    }

    public function getSingularUnprefixedName(): string
    {
        return 'org';
    }

    public function getAlias(): string
    {
        return 'org';
    }

    public function getTableVersion(): string
    {
        return '1';
    }

    public function getColumns(): array
    {
        return [
            (new PrimaryKeyFactory())->toColumn(),
            new Column('name', 'VARCHAR', [255], 'NOT NULL'),
            new Column('slug', 'VARCHAR', [255], 'NOT NULL'),
            new Column('status', 'VARCHAR', [50], 'NOT NULL DEFAULT \'active\''),
            new Column('apiKey', 'VARCHAR', [255], 'NOT NULL'),
            new Column('apiSecret', 'VARCHAR', [255], 'NOT NULL'),
            (new DateCreatedFactory())->toColumn(),
            (new DateModifiedFactory())->toColumn(),
        ];
    }

    public function getIndices(): array
    {
        return [
            new Index(['slug'], null, 'UNIQUE'),
            new Index(['apiKey'], null, 'UNIQUE'),
            new Index(['status'], 'statusIndex', 'INDEX'),
        ];
    }
}
