<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Loader;

use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Facade\Interfaces\HasFacades;
use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasLoadCondition;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Vendor\PHPNomad\Loader\Traits\CanLoadInitializers;

class Bootstrapper implements Loadable
{
    use CanLoadInitializers;

    public function __construct(InstanceProvider $container, ...$initializers)
    {
        $this->container = $container;
        $this->initializers = $initializers;
    }

    /**
     * @inheritDoc
     */
    public function load(): void
    {
        $this->loadInitializers();
    }
}
