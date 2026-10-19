<?php

namespace Siren\Configs\Database\Service\Datastores\Config;

use Siren\Configs\Core\Models\Config;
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

class ConfigsTable extends Table
{
    /*
     * Lengths of the text columns that API fields are stored in. The column
     * definitions below and the request validations both read them, so the
     * limit the API enforces cannot drift from the column.
     */
    public const VALUE_LENGTH = Config::VALUE_LENGTH;

    /*
     * Width of the stored value column. Wider than VALUE_LENGTH because
     * Cloud stores credentials encrypted, and a sealed value carries a
     * nonce, an authentication tag, and base64 overhead on top of the text.
     *
     * @see \Siren\Configs\Service\Services\EncryptingConfigValueProtector
     */
    public const STORED_VALUE_LENGTH = Config::STORED_VALUE_LENGTH;

    use HasTenantColumns;

    public function __construct(
        HasLocalDatabasePrefix  $localPrefixProvider,
        HasGlobalDatabasePrefix $globalPrefixProvider,
        HasCharsetProvider      $charsetProvider,
        HasCollateProvider      $collateProvider,
        TableSchemaService      $tableSchemaService,
        TenantColumnProvider    $tenantColumns
    )
    {
        parent::__construct($localPrefixProvider, $globalPrefixProvider, $charsetProvider, $collateProvider, $tableSchemaService);
        $this->tenantColumns = $tenantColumns;
    }

    /** @inheritdoc */
    public function getUnprefixedName(): string
    {
        return 'configs';
    }

    /** @inheritDoc */
    public function getAlias(): string
    {
        return 'cfg';
    }

    public function getTableVersion(): string
    {
        return '4';
    }

    /** @inheritDoc */
    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            new Column('type', 'VARCHAR', [255], 'NOT NULL'),
            new Column('subtype', 'VARCHAR', [255], 'NOT NULL'),
            new Column('configKey', 'VARCHAR', [255], 'NOT NULL'),
            new Column('value', 'VARCHAR', [self::STORED_VALUE_LENGTH]),
        ]);
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        $identity = $this->tenantColumns->scopeIndex(['type', 'subtype', 'configKey']);
        return $this->mergeTenantIndices([
            new Index($identity, '', 'PRIMARY KEY'),
            new Index($identity, 'type_subtype_key', 'INDEX')
        ]);
    }

    public function getSingularUnprefixedName(): string
    {
        return 'config';
    }
}
