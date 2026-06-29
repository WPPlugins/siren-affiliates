<?php

namespace Siren\Configs\Core\Datastores\Config\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Configs\Core\Models\Config;

interface ConfigDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts
{
    /**
     * Retrieves a configuration object or returns a default value if not found.
     *
     * This method attempts to fetch a Config instance identified by the type, subtype, and key parameters.
     * If the configuration is not found, it returns a new Config instance initialized with the provided default value.
     *
     * @template T
     * @param string $type The configuration type.
     * @param string $subtype The configuration subtype.
     * @param string $key The configuration key.
     * @param T $default The default value to return if the configuration is not found. Defaults to null.
     * @return T|Config Returns the Config instance if found, or a Config with the default value if not found.
     */
    public function getConfig(string $type, string $subtype, string $key, $default = null);

    /**
     * Retrieves the value of a specific configuration setting.
     *
     * @param string $type The configuration type.
     * @param string $subtype The configuration subtype.
     * @param string $key The configuration key.
     * @param mixed $default The default value to return if the configuration is not found.
     * @return mixed The configuration value, or the default value if not found.
     */
    public function getConfigValue(string $type, string $subtype, string $key, $default = null);

    /**
     * Sets or updates a configuration value in the datastore.
     *
     * If a configuration with the specified type, subtype, and key exists, it will be updated; otherwise, a new configuration will be created.
     *
     * @param string $type The configuration type.
     * @param string $subtype The configuration subtype.
     * @param string $key The configuration key.
     * @param mixed $value The configuration value to store.
     * @return void
     * @throws DatastoreErrorException
     */
    public function setConfig(string $type, string $subtype, string $key, $value): void;

    /**
     * Deletes a configuration setting from the datastore.
     *
     * @param string $type The configuration type.
     * @param string $subtype The configuration subtype.
     * @param string $key The configuration key to delete.
     * @return void
     */
    public function deleteConfig(string $type, string $subtype, string $key): void;
}