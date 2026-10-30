<?php

namespace Siren\Conversions\Database\Service\Datastores\Conversion;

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
use Siren\Conversions\Core\Models\Conversion;
use Siren\Organizations\Core\Interfaces\TenantColumnProvider;
use Siren\Organizations\Service\Traits\HasTenantColumns;
use Siren\Properties\Core\Interfaces\PropertyColumnProvider;
use Siren\Properties\Service\Traits\HasPropertyColumns;

class ConversionsTable extends Table
{
    /*
     * Lengths of the text columns that API fields are stored in. The model
     * owns the limit, so the column below and the request validations
     * cannot drift apart.
     */
    public const TYPE_LENGTH = Conversion::TYPE_LENGTH;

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
        return 'conversions';
    }

    /** @inheritDoc */
    public function getAlias(): string
    {
        return 'eng';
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
            new Column('type', 'VARCHAR', [self::TYPE_LENGTH], 'NOT NULL'),
            new Column('status', 'VARCHAR', [255], 'NOT NULL'),
            new Column('engagementId', 'BIGINT', null, 'NOT NULL'),
            new Column('transactionId', 'BIGINT'),
            new Column('obligationId', 'BIGINT'),
            // Whether the engagement won a reward that came to nothing. The
            // engine creates no obligation for it, so this records the win
            // a renewal pays on. See Conversion::wonZeroReward().
            new Column('wonZeroReward', 'TINYINT', [1], 'NOT NULL DEFAULT 0'),
            (new DateCreatedFactory())->toColumn()
        ]));
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        return $this->mergeTenantIndices($this->mergePropertyIndices([
            new Index(['transactionId'], 'transactionIndex', 'INDEX'),
            new Index(['engagementId'], 'engagementId', 'INDEX'),
            new Index(['obligationId'], 'obligationId', 'INDEX')
        ]));
    }

    public function getSingularUnprefixedName(): string
    {
        return 'conversion';
    }
}
