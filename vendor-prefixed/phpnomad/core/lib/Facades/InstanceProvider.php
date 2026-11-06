<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Core\Facades;

use Siren\Vendor\PHPNomad\Di\Exceptions\DiException;
use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider as InstanceProviderAbstract;
use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;

/**
 * @extends Facade<InstanceProviderAbstract>
 */
class InstanceProvider extends Facade
{
    use WithInstance;

    /**
     * Get an instance of the class, with dependencies autowired
     *
     * @template T of object
     * @param class-string<T> $abstract
     * @return T
     * @throws DiException
     */
    public static function get(string $abstract): object
    {
        return static::instance()->getContainedInstance()->get($abstract);
    }

    protected function abstractInstance(): string
    {
        return InstanceProviderAbstract::class;
    }
}