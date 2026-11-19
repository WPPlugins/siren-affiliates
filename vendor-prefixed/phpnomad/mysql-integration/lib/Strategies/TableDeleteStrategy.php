<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\MySql\Integration\Strategies;

use Siren\Vendor\PHPNomad\Database\Exceptions\TableDropFailedException;
use Siren\Vendor\PHPNomad\Database\Interfaces\TableDeleteStrategy as CoreTableDeleteStrategy;
use Siren\Vendor\PHPNomad\MySql\Integration\Interfaces\DatabaseStrategy;

class TableDeleteStrategy implements CoreTableDeleteStrategy
{
    protected DatabaseStrategy $db;

    public function __construct(DatabaseStrategy $db)
    {
        $this->db = $db;
    }

    /**
     * Drops the specified table.
     *
     * @param string $tableName
     * @return void
     * @throws TableDropFailedException
     */
    public function delete(string $tableName): void
    {
        try {
            $query = $this->db->parse("DROP TABLE IF EXISTS ?n", $tableName);
            $this->db->query($query);
        } catch (\Exception $e) {
            throw new TableDropFailedException(\esc_html($e->getMessage()), $e->getCode(), $e);
        }
    }
}