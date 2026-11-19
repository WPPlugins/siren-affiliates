<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Facade\Interfaces;

use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;

interface HasFacades
{
    /**
     * @return Facade<object>[]
     */
    public function getFacades(): array;
}