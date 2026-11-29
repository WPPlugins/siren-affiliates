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

interface TableExistsStrategy
{
    /**
     * Check if a table exists in the database.
     *
     * @param string $tableName Name of the table to check.
     *
     * @return bool True if the table exists, false otherwise.
     */
    public function exists(string $tableName): bool;
}
