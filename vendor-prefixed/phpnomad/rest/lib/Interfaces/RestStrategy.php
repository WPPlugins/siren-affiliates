<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 30-October-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Rest\Interfaces;

interface RestStrategy
{
    /**
     * @param callable(): Controller $controllerGetter
     * @return mixed
     */
    public function registerRoute(callable $controllerGetter);
}