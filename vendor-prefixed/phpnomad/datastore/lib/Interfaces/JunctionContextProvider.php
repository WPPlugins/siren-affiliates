<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Datastore\Interfaces;

interface JunctionContextProvider
{
    /**
     * Gets the resource identifier
     *
     * @return string
     */
    public function getResource(): string;

    /**
     * Gets the datastore that binds to the opposite table.
     *
     * @return Datastore&DatastoreHasPrimaryKey
     */
    public function getDatastore(): Datastore;

    /**
     * Gets the name of the primary junction field that binds this record to the other record.
     *
     * @return string
     */
    public function getJunctionFieldName(): string;
}