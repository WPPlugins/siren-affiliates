<?php

namespace Siren\Products\Database\Service\Datastores\ProductMergeSuggestion;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Index;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCharsetProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCollateProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasGlobalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasLocalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Organizations\Core\Interfaces\TenantColumnProvider;
use Siren\Organizations\Service\Traits\HasTenantColumns;
use Siren\StoreRecords\Service\Traits\HasMergeSuggestionColumns;

/**
 * Suggestions that two Siren products may be one, one row for each pair of
 * products, with the column set every kind's suggestion table shares
 * ({@see \Siren\StoreRecords\Core\Models\MergeSuggestion}).
 */
class ProductMergeSuggestionsTable extends Table
{
    use HasTenantColumns;
    use HasMergeSuggestionColumns;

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
        return 'productMergeSuggestions';
    }

    public function getSingularUnprefixedName(): string
    {
        return 'productMergeSuggestion';
    }

    public function getAlias(): string
    {
        return 'productsuggest';
    }

    public function getTableVersion(): string
    {
        return '1';
    }

    /**
     * @return Column[]
     */
    public function getColumns(): array
    {
        return $this->mergeSuggestionColumns();
    }

    /**
     * @return Index[]
     */
    public function getIndices(): array
    {
        return $this->mergeSuggestionIndices();
    }
}
