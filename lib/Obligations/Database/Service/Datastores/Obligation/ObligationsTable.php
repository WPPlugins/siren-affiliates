<?php

namespace Siren\Obligations\Database\Service\Datastores\Obligation;

use Siren\Obligations\Core\Models\Obligation;
use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateCreatedFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateModifiedFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\PrimaryKeyFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Index;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCharsetProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCollateProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasGlobalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasLocalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Organizations\Core\Interfaces\TenantColumnProvider;
use Siren\Organizations\Service\Traits\HasTenantColumns;
use Siren\Properties\Core\Interfaces\PropertyColumnProvider;
use Siren\Properties\Service\Traits\HasPropertyColumns;

class ObligationsTable extends Table
{
    /*
     * Lengths of the text columns that API fields are stored in. The column
     * definitions below and the request validations both read them, so the
     * limit the API enforces cannot drift from the column.
     */
    public const AWARD_TYPE_LENGTH = Obligation::AWARD_TYPE_LENGTH;

    use HasTenantColumns;
    use HasPropertyColumns;

    public function __construct(
        HasLocalDatabasePrefix  $localPrefixProvider,
        HasGlobalDatabasePrefix $globalPrefixProvider,
        HasCharsetProvider      $charsetProvider,
        HasCollateProvider      $collateProvider,
        TableSchemaService      $tableSchemaService,
        TenantColumnProvider    $tenantColumns,
        PropertyColumnProvider  $propertyColumns
    )
    {
        parent::__construct($localPrefixProvider, $globalPrefixProvider, $charsetProvider, $collateProvider, $tableSchemaService);
        $this->tenantColumns = $tenantColumns;
        $this->propertyColumns = $propertyColumns;
    }

    /** @inheritdoc */
    public function getUnprefixedName(): string
    {
        return 'obligations';
    }

    /** @inheritDoc */
    public function getAlias(): string
    {
        return 'oblig';
    }

    public function getTableVersion(): string
    {
        return '5';
    }

    /** @inheritDoc */
    public function getColumns(): array
    {
        return $this->mergeTenantColumns($this->mergePropertyColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('collaboratorId', 'BIGINT', null),
            new Column('payoutId', 'BIGINT', null),
            new Column('status', 'VARCHAR', [255]),
            new Column('awardType', 'VARCHAR', [self::AWARD_TYPE_LENGTH]),
            new Column('value', 'BIGINT', null),
            // The Property whose migration brought it in store credit, while
            // an org admin has not approved that store's imported store
            // credit. Negative once rejected. Held money can't be paid out.
            new Column('heldForProperty', 'BIGINT', null, 'NULL DEFAULT NULL'),
            (new DateCreatedFactory())->toColumn(),
            (new DateModifiedFactory())->toColumn()
        ]));
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        return $this->mergeTenantIndices($this->mergePropertyIndices([
            new Index(['collaboratorId'], 'collaboratorIndex', 'INDEX'),
            new Index(['payoutId'], 'payoutIndex', 'INDEX'),
            new Index(['heldForProperty'], 'heldForPropertyIndex', 'INDEX'),
        ]));
    }

    public function getSingularUnprefixedName(): string
    {
        return 'obligation';
    }
}
