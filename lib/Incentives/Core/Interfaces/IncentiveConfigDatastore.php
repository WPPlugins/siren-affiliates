<?php

namespace Siren\Incentives\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Configs\Core\Models\Config;

interface IncentiveConfigDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts
{
    /**
     * Gets the incentive configuration value based on the provided program ID.
     *
     * @param int $programId
     * @param string $key
     * @param null $default
     * @return mixed
     */
    public function getConfig(int $programId, string $key, $default = null);

    /**
     * Sets an incentive configuration value for a specific program.
     *
     * @param int $programId The program identifier.
     * @param string $key The configuration key.
     * @param mixed $value The configuration value to store.
     * @return $this
     * @throws DatastoreErrorException If the configuration cannot be saved.
     */
    public function setConfig(int $programId, string $key, $value);

    /**
     * @param int $programId
     * @return Config[]
     */
    public function getConfigs(int $programId): array;

    /**
     * Deletes a specific incentive configuration entry for a program.
     *
     * @param int $programId The unique identifier of the program.
     * @param string $key The configuration key to delete.
     * @return void
     * @see IncentiveConfigDatastore::setConfig()
     * @see IncentiveConfigDatastore::getConfig()
     */
    public function deleteConfig(int $programId, string $key);
}