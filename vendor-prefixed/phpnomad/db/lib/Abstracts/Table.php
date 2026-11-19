<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Database\Abstracts;

use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCharsetProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCollateProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasGlobalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasLocalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Interfaces\Table as CoreTable;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Vendor\PHPNomad\Utils\Helpers\Str;

abstract class Table implements CoreTable
{
    protected HasLocalDatabasePrefix $localPrefixProvider;
    protected HasGlobalDatabasePrefix $globalPrefixProvider;
    protected HasCharsetProvider $charsetProvider;
    protected HasCollateProvider $collateProvider;
    protected TableSchemaService $tableSchemaService;

    public function __construct(
        HasLocalDatabasePrefix  $localPrefixProvider,
        HasGlobalDatabasePrefix $globalPrefixProvider,
        HasCharsetProvider      $charsetProvider,
        HasCollateProvider      $collateProvider,
        TableSchemaService      $tableSchemaService
    )
    {
        $this->tableSchemaService = $tableSchemaService;
        $this->localPrefixProvider = $localPrefixProvider;
        $this->globalPrefixProvider = $globalPrefixProvider;
        $this->charsetProvider = $charsetProvider;
        $this->collateProvider = $collateProvider;
    }

    /**
     * Retrieves the database table name.
     *
     * @return string
     */
    public function getName(): string
    {
        return Str::append($this->globalPrefixProvider->getGlobalDatabasePrefix(), '_')
            . Str::append($this->localPrefixProvider->getLocalDatabasePrefix(), '_')
            . $this->getUnprefixedName();
    }

    /** @inheritdoc */
    abstract public function getUnprefixedName(): string;

    /**
     * Get the charset of the table.
     *
     * @return ?string
     */
    public function getCharset(): ?string
    {
        return $this->charsetProvider->getCharset();
    }

    /**
     * Get the collation of the table.
     *
     * @return ?string
     */
    public function getCollation(): ?string
    {
        return $this->collateProvider->getCollation();
    }

    /** @inheritDoc */
    public function getFieldsForIdentity(): array
    {
        return Arr::map($this->tableSchemaService->getPrimaryColumnsForTable($this), fn(Column $column) => $column->getName());
    }
}
