<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Rest\Interfaces;

interface HasControllers
{
    /**
     * @return class-string<Controller>[]
     */
    public function getControllers(): array;
}