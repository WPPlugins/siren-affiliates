<?php

namespace Siren\Core\Facades;

use Siren\Vendor\PHPNomad\Di\Exceptions\DiException;
use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;

/**
 * Siren's own container, for the few places that can't take a dependency in
 * their constructor, such as a task's static `fromPayload()` or a model.
 *
 * Use constructor injection everywhere else. A hook or an initializer that
 * runs later reads the container it was given at boot.
 *
 * PHPNomad's own facades, such as its InstanceProvider facade, are not
 * Siren's. The WordPress editions and the Siren Cloud connector ship
 * PHPNomad under its own names, and so does any other plugin built on it, so
 * those facades are one global that every such plugin sets as it boots. The
 * plugin that boots last owns them, and Siren code that asks them for a Siren
 * service then asks another plugin's container. This facade is Siren's class,
 * with its own instance, so only Siren's boot sets it.
 *
 * @extends Facade<InstanceProvider>
 */
final class SirenInstanceProvider extends Facade
{
    use WithInstance;

    /**
     * Resolves an instance from Siren's container.
     *
     * @template T of object
     * @param class-string<T> $abstract
     * @return T
     * @throws DiException When Siren has not booted, or nothing binds the abstract.
     */
    public static function get(string $abstract): object
    {
        $facade = static::instance();

        if (!isset($facade->container)) {
            throw new DiException(\esc_html('Siren has not booted, so there is no Siren container to resolve ' . $abstract . ' from.'));
        }

        return $facade->getContainedInstance()->get($abstract);
    }

    /** @inheritDoc */
    protected function abstractInstance(): string
    {
        return InstanceProvider::class;
    }
}
