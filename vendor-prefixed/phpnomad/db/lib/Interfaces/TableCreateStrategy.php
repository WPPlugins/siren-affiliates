<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Database\Interfaces;

use Siren\Vendor\PHPNomad\Database\Exceptions\TableCreateFailedException;

interface TableCreateStrategy {
    /**
     * Create a table based on the provided table definition.
     *
     * @param Table $table The table definition.
     *
     * @return void
     * @throws TableCreateFailedException
     */
    public function create(Table $table): void;
}
