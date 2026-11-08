<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Di\Traits;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;

trait HasSettableContainer
{
    protected InstanceProvider $container;

    /**
     * @param InstanceProvider $container
     * @return $this
     */
    public function setContainer(InstanceProvider $container)
    {
        $this->container = $container;

        return $this;
    }
}