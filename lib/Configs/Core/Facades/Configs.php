<?php

namespace Siren\Configs\Core\Facades;

use Siren\Vendor\PHPNomad\Database\Traits\WithModelAdapterFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreFacadeMethods;
use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Configs\Core\Models\Adapters\ConfigAdapter;
use Siren\Configs\Core\Models\Config;

/**
 * Facade for ConfigDatastore.
 *
 * Provides a public static interface to the Config datastore for managing
 * system-wide configuration key-value pairs organized by type and subtype.
 *
 * @method static ConfigDatastore getContainedInstance() Gets the underlying datastore instance
 * @method static void update(array $args) Updates a config record
 * @method static void create(array $args) Creates a new config record
 * @method static array getDataFromModel(Config $model) Converts model to array
 * @method static Config buildModelFromArray(array $data) Builds model from array
 * @method static int countAndWhere(array $args) Counts records matching criteria
 * @method static Config[] andWhere(array $args) Queries records matching criteria
 *
 * @package Siren\Configs\Core\Facades
 *
 * */
class Configs extends Facade
{
    use WithDatastoreFacadeMethods;
    use WithModelAdapterFacadeMethods;
    use WithInstance;

    /**
     * Gets a config object, falling back to the default when it is not set.
     *
     * @template T
     * @param string $type
     * @param string $subtype
     * @param string $key
     * @param T $default
     * @return T|Config
     */
    public static function getConfig(string $type, string $subtype, string $key, $default = null)
    {
        return static::instance()->getContainedInstance()->getConfig($type, $subtype, $key, $default);
    }

    /**
     * Gets all the configurations in the specific group.
     *
     * @param string $type
     * @param string $subtype
     * @return array
     * @throws DatastoreErrorException
     */
    public static function getConfigGroup(string $type, string $subtype): array
    {
        return static::instance()->getContainedInstance()->getConfigGroup($type, $subtype);
    }

    /**
     * Gets a single configuration value, falling back to the default when it is not set.
     *
     * @param string $type
     * @param string $subtype
     * @param string $key
     * @param $default
     * @return mixed
     */
    public static function getConfigValue(string $type, string $subtype, string $key, $default = null)
    {
        return static::instance()->getContainedInstance()->getConfigValue($type, $subtype, $key, $default);
    }


    /** @inheritDoc */
    protected function getModelAdapterInstance(): string
    {
        return ConfigAdapter::class;
    }

    /** @inheritDoc */
    protected function abstractInstance(): string
    {
        return ConfigDatastore::class;
    }
}