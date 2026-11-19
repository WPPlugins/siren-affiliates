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
    public const SLUG_LENGTH = 255;
    /** Length of a text column. Request validations read it from here. */
    public const NAME_LENGTH = 255;

    /** An IANA name is under 64 characters. */
    public const TIME_ZONE_LENGTH = 64;

    /** An OrgLogoKey is under 64 characters. */
    public const LOGO_KEY_LENGTH = 64;

    /** A logo address: the public base plus `/org-logos/` and the key. */
    public const LOGO_URL_LENGTH = 512;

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
        return '3';
    }

    public function getColumns(): array
    {
        return [
            (new PrimaryKeyFactory())->toColumn(),
            new Column('name', 'VARCHAR', [self::NAME_LENGTH], 'NOT NULL'),
            new Column('slug', 'VARCHAR', [self::SLUG_LENGTH], 'NOT NULL'),
            new Column('status', 'VARCHAR', [50], 'NOT NULL DEFAULT \'active\''),
            new Column('apiKey', 'VARCHAR', [255], 'NOT NULL'),
            new Column('apiSecret', 'VARCHAR', [255], 'NOT NULL'),
            // An IANA name such as America/New_York. Only reads use it, to say
            // which days a moment falls on. Analytics stores every moment in UTC.
            new Column('timeZone', 'VARCHAR', [self::TIME_ZONE_LENGTH], "NOT NULL DEFAULT 'UTC'"),
            // The org's logo (Cloud only): the stored image's name, and the
            // address every reader shows beside the name. Both null when the
            // org has none. See docs/architecture/org-logo.md.
            new Column('logoKey', 'VARCHAR', [self::LOGO_KEY_LENGTH], 'NULL DEFAULT NULL'),
            new Column('logoUrl', 'VARCHAR', [self::LOGO_URL_LENGTH], 'NULL DEFAULT NULL'),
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
