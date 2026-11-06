<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Database\Traits;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;

trait WithDatabaseJunctionContextProvider
{

    /**
     * @return Datastore
     */
    public function getDatastore(): Datastore
    {
        return $this->handler;
    }

    /**
     * @return string
     */
    public function getJunctionFieldName(): string
    {
        return $this->junctionTableNamingService->getJunctionColumnNameFromTable($this->table);
    }

    /**
     * @return string
     */
    public function getResource(): string
    {
        return $this->table->getSingularUnprefixedName();
    }
}