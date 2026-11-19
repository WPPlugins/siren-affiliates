<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Integrations\WordPress\Strategies;

use Siren\Vendor\PHPNomad\Database\Interfaces\TableExistsStrategy as CoreTableExistsStrategy;
use Siren\Vendor\PHPNomad\Integrations\WordPress\Traits\CanModifyWordPressDatabase;

class TableExistsStrategy implements CoreTableExistsStrategy
{
    use CanModifyWordPressDatabase;

    /**
     * Returns true if the specified table exists.
     *
     * @param string $tableName
     * @return bool
     */
    public function exists(string $tableName): bool
    {
        return $this->wpdbGetVar("SHOW TABLES LIKE %s", $tableName) === $tableName;
    }
}