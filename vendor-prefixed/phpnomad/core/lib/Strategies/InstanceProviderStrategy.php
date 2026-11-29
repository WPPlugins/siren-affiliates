<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Core\Strategies;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;

class InstanceProviderStrategy implements InstanceProvider
{
    protected InstanceProvider $container;

    public function __construct(InstanceProvider $container)
    {
        $this->container = $container;
    }

    public function get(string $abstract): object
    {
        return $this->container->get($abstract);
    }
}