<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Integrations\WordPress\Strategies;

use Siren\Vendor\PHPNomad\Database\Exceptions\TableDropFailedException;
use Siren\Vendor\PHPNomad\Database\Interfaces\TableDeleteStrategy as CoreTableDeleteStrategy;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Integrations\WordPress\Traits\CanModifyWordPressDatabase;

class TableDeleteStrategy implements CoreTableDeleteStrategy
{
    use CanModifyWordPressDatabase;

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
            $this->wpdbQuery('DROP TABLE IF EXISTS %i', $tableName);
        } catch (DatastoreErrorException $e) {
            throw new TableDropFailedException(\esc_html($e->getMessage()), $e->getCode(), $e);
        }
    }
}