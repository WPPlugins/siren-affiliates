<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Database\Interfaces;

use Siren\Vendor\PHPNomad\Database\Exceptions\TableCreateFailedException;
use Siren\Vendor\PHPNomad\Database\Exceptions\TableDropFailedException;
use Siren\Vendor\PHPNomad\Database\Exceptions\TableNotFoundException;

interface TableDeleteStrategy {
    /**
     * Drop or delete a table from the database.
     *
     * @param string $tableName Name of the table to drop.
     *
     * @return void
     * @throws TableDropFailedException
     */
    public function delete(string $tableName): void;
}
