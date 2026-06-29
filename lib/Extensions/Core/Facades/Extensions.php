<?php

namespace Siren\Extensions\Core\Facades;

use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;
use Siren\Extensions\Core\Interfaces\Extension;
use Siren\Extensions\Core\Interfaces\ExtensionStorageService;

/**
 * Facade for ExtensionStorageService.
 *
 * Provides a public static interface to the Extension storage service for managing
 * extensions (plugins or add-ons that extend Siren's functionality in specific contexts).
 *
 * @method static ExtensionStorageService getContainedInstance() Gets the underlying storage service instance
 *
 * @package Siren\Extensions\Core\Facades
 */
class Extensions extends Facade
{
    use WithInstance;

    /**
     * Add an extension to the registry.
     *
     * @param string $id Unique identifier for the extension
     * @param callable $modelGetter Callable that returns the extension model when invoked
     * @return mixed
     */
    public static function add(string $id, callable $modelGetter)
    {
        return static::instance()->getContainedInstance()->add($id, $modelGetter);
    }

    /**
     * Get an extension by ID.
     *
     * @param string $id The unique identifier for the extension
     * @return Extension|null The extension model or null if not found
     */
    public static function get(string $id): ?Extension
    {
        return static::instance()->getContainedInstance()->get($id);
    }

    /**
     * Delete an extension from the registry.
     *
     * @param string $id The unique identifier for the extension to delete
     * @return void
     */
    public static function delete(string $id): void
    {
        static::instance()->getContainedInstance()->delete($id);
    }

    /**
     * Get all registered extensions.
     *
     * @return array Array of all registered extensions
     */
    public static function getExtensions(): array
    {
        return static::instance()->getContainedInstance()->getExtensions();
    }

    /** @inheritDoc */
    protected function abstractInstance(): string
    {
        return ExtensionStorageService::class;
    }
}