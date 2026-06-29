<?php

namespace Siren\Incentives\Core\Facades;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;
use Siren\Configs\Core\Models\Config;
use Siren\Incentives\Core\Interfaces\IncentiveConfigDatastore;
use Siren\Incentives\Core\Interfaces\IncentiveStorageService;

/**
 * Facade for IncentiveStorageService and IncentiveConfigDatastore.
 *
 * Provides a public static interface for managing incentive structures and their configurations.
 * This facade wraps both the incentive storage service (for registering incentive types) and
 * the incentive config datastore (for managing program-specific incentive settings).
 *
 * @method static IncentiveStorageService getContainedInstance() Gets the underlying incentive storage service instance
 *
 * @package Siren\Incentives\Core\Facades
 *
 * To extend this facade, bind your custom implementation to IncentiveStorageService in the DI container.
 * For incentive config operations, bind your implementation to IncentiveConfigDatastore.
 */
class Incentives extends Facade
{
    use WithInstance;

    /**
     * Registers an incentive type with the storage service.
     *
     * @param string $id The unique identifier for the incentive type
     * @param callable $modelGetter Callable that returns the incentive model instance
     * @return void
     */
    public static function add(string $id, callable $modelGetter): void
    {
        static::instance()->getContainedInstance()->add($id, $modelGetter);
    }

    /**
     * Gets an incentive configuration value for a specific program.
     *
     * @param int $programId The program ID
     * @param string $key The configuration key
     * @param mixed $default The default value if config doesn't exist
     * @return mixed The configuration value
     */
    public static function getConfig(int $programId, string $key, $default = null)
    {
        return static::getConfigDatastore()->getConfig($programId, $key, $default);
    }

    /**
     * Sets an incentive configuration value for a specific program.
     *
     * @param int $programId The program ID
     * @param string $key The configuration key
     * @param mixed $value The configuration value
     * @return IncentiveConfigDatastore Fluent interface
     */
    public static function setConfig(int $programId, string $key, $value): IncentiveConfigDatastore
    {
        return static::getConfigDatastore()->setConfig($programId, $key, $value);
    }

    /**
     * Gets all incentive configurations for a specific program.
     *
     * @param int $programId The program ID
     * @return Config[] Array of configuration models
     * @throws DatastoreErrorException
     */
    public static function getConfigs(int $programId): array
    {
        return static::getConfigDatastore()->getConfigs($programId);
    }

    /**
     * Deletes an incentive configuration for a specific program.
     *
     * @param int $programId The program ID
     * @param string $key The configuration key
     * @return void
     */
    public static function deleteConfig(int $programId, string $key): void
    {
        static::getConfigDatastore()->deleteConfig($programId, $key);
    }

    /**
     * Gets the IncentiveConfigDatastore instance.
     *
     * @return IncentiveConfigDatastore
     */
    protected static function getConfigDatastore(): IncentiveConfigDatastore
    {
        return \Siren\Vendor\PHPNomad\Di\Container\Container::get(IncentiveConfigDatastore::class);
    }

    /** @inheritDoc */
    protected function abstractInstance(): string
    {
        return IncentiveStorageService::class;
    }
}