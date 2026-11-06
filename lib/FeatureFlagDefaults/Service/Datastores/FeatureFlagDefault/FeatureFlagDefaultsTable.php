<?php

namespace Siren\FeatureFlagDefaults\Service\Datastores\FeatureFlagDefault;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\PrimaryKeyFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Index;

/**
 * The feature flags the platform turns on for every new org, one row each.
 *
 * Not tenant-scoped and with no org column: it belongs to the platform, not
 * to any org. Each org keeps its own flags in its own config.
 */
class FeatureFlagDefaultsTable extends Table
{
    /** The longest flag name. */
    public const FLAG_LENGTH = 64;

    /** @inheritDoc */
    public function getUnprefixedName(): string
    {
        return 'feature_flag_defaults';
    }

    /** @inheritDoc */
    public function getAlias(): string
    {
        return 'ffd';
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
            new Column('flag', 'VARCHAR', [self::FLAG_LENGTH], 'NOT NULL'),
        ];
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        return [
            new Index(['flag'], 'flagUnique', 'UNIQUE'),
        ];
    }

    /** @inheritDoc */
    public function getSingularUnprefixedName(): string
    {
        return 'feature_flag_default';
    }
}
