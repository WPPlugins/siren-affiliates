<?php

namespace Siren\Programs\Database\Service\Datastores\ProgramPostConversionAction;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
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
 * Junction `(orgId, programId, actionType)` binding {@see \Siren\Programs\Core\Models\Program}
 * to a registered {@see \Siren\Programs\Core\Interfaces\PostConversionActionStrategy}.
 *
 * No args column on the join — concrete strategies own their own structured config in their
 * own datastores when they need any. The unique index `(programId, actionType)` enforces "one
 * binding per program+action" so re-applying a recipe is idempotent.
 */
class ProgramPostConversionActionsTable extends Table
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

    public function getAlias(): string
    {
        return 'pgmpca';
    }

    public function getTableVersion(): string
    {
        return '1';
    }

    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('programId', 'BIGINT', null, 'NOT NULL'),
            new Column('actionType', 'VARCHAR', [255], 'NOT NULL'),
        ]);
    }

    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index(['programId'], 'programIdIndex', 'INDEX'),
            new Index(['programId', 'actionType'], null, 'UNIQUE'),
        ]);
    }

    public function getSingularUnprefixedName(): string
    {
        return 'program_post_conversion_action';
    }

    public function getUnprefixedName(): string
    {
        return 'program_post_conversion_actions';
    }
}
