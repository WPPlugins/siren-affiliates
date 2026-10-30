<?php

namespace Siren\Obligations\Database\Service\Datastores\ObligationSupersession;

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
use Siren\Obligations\Core\Enums\ObligationSupersessionReasons;
use Siren\Obligations\Core\Models\ObligationSupersession;
use Siren\Organizations\Core\Interfaces\TenantColumnProvider;
use Siren\Organizations\Service\Traits\HasTenantColumns;

/**
 * Which obligation replaced which, scoped per org.
 *
 * One row per rejected obligation. `supersedingObligationId` is null when the
 * reward came to nothing and no obligation replaced it. The `orgId` column
 * lets an organization's erase find the table without a list.
 *
 * @see ObligationSupersession
 */
class ObligationSupersessionsTable extends Table
{
    use HasTenantColumns;

    public function __construct(
        HasLocalDatabasePrefix  $localPrefixProvider,
        HasGlobalDatabasePrefix $globalPrefixProvider,
        HasCharsetProvider      $charsetProvider,
        HasCollateProvider      $collateProvider,
        TableSchemaService      $tableSchemaService,
        TenantColumnProvider    $tenantColumns
    ) {
        parent::__construct($localPrefixProvider, $globalPrefixProvider, $charsetProvider, $collateProvider, $tableSchemaService);
        $this->tenantColumns = $tenantColumns;
    }

    public function getUnprefixedName(): string
    {
        return 'obligation_supersessions';
    }

    public function getAlias(): string
    {
        return 'oblsup';
    }

    public function getTableVersion(): string
    {
        return '1';
    }

    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('supersededObligationId', 'BIGINT', null, 'NOT NULL'),
            new Column('supersedingObligationId', 'BIGINT', null, 'NULL DEFAULT NULL'),
            new Column('transactionId', 'BIGINT', null, 'NULL DEFAULT NULL'),
            new Column('reason', 'VARCHAR', [ObligationSupersessionReasons::MAX_LENGTH], 'NOT NULL'),
            new Column('changeReference', 'VARCHAR', [ObligationSupersession::CHANGE_REFERENCE_LENGTH], 'NULL DEFAULT NULL'),
            (new DateCreatedFactory())->toColumn(),
        ]);
    }

    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index(['supersededObligationId'], 'supersededIndex', 'INDEX'),
            new Index(['supersedingObligationId'], 'supersedingIndex', 'INDEX'),
            new Index(['transactionId'], 'transactionIndex', 'INDEX'),
        ]);
    }

    public function getSingularUnprefixedName(): string
    {
        return 'obligation_supersession';
    }
}
