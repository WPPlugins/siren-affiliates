<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Database\Interfaces;

use Siren\Vendor\PHPNomad\Database\Exceptions\TableUpdateFailedException;

interface TableUpdateStrategy
{
    /**
     * Sync a table's columns based on the provided table definition.
     *
     * @param Table $table The table definition.
     *
     * @return void
     * @throws TableUpdateFailedException
     */
    public function syncColumns(Table $table): void;
}