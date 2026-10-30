<?php

namespace Siren\Utilities\Service\Datastores\Moment;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateCreatedFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\PrimaryKeyFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Index;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCharsetProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCollateProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasGlobalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasLocalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Organizations\Core\Interfaces\TenantColumnProvider;
use Siren\Organizations\Service\Traits\HasTenantColumns;

/**
 * The moments Siren has announced, one row per moment key, for
 * {@see \Siren\Utilities\Core\Interfaces\MomentLedger}.
 *
 * The key is unique per org, so two requests that announce the same moment
 * at once cannot both record it. Every edition creates the table.
 */
class MomentsTable extends Table
{
    use HasTenantColumns;

    /** The org-scoped unique index on the key. */
    public const MOMENT_KEY_INDEX = 'momentKeyIndex';

    /** The longest key the column stores as given. A longer one is stored as its hash. */
    public const MOMENT_KEY_LENGTH = 191;

    public function __construct(
        HasLocalDatabasePrefix  $localPrefixProvider,
        HasGlobalDatabasePrefix $globalPrefixProvider,
        HasCharsetProvider      $charsetProvider,
        HasCollateProvider      $collateProvider,
        TableSchemaService      $tableSchemaService,
        TenantColumnProvider    $tenantColumns
    ) {
        /** @phpstan-ignore staticMethod.notFound (parent Table::__construct exists; PHPStan abstract-constructor false-positive, the same one LocksTable carries) */
        parent::__construct($localPrefixProvider, $globalPrefixProvider, $charsetProvider, $collateProvider, $tableSchemaService);
        $this->tenantColumns = $tenantColumns;
    }

    public function getUnprefixedName(): string
    {
        return 'moments';
    }

    public function getAlias(): string
    {
        return 'mo';
    }

    public function getTableVersion(): string
    {
        return '1';
    }

    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('momentKey', 'VARCHAR', [self::MOMENT_KEY_LENGTH], 'NOT NULL'),
            (new DateCreatedFactory())->toColumn(),
        ]);
    }

    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index($this->tenantColumns->scopeIndex(['momentKey']), self::MOMENT_KEY_INDEX, 'UNIQUE'),
        ]);
    }

    public function getSingularUnprefixedName(): string
    {
        return 'moment';
    }
}
