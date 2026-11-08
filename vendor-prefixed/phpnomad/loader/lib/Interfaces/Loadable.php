<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Loader\Interfaces;

use Siren\Vendor\PHPNomad\Loader\Exceptions\LoaderException;

interface Loadable
{
    /**
     * Loads this thing.
     * @return void
     * @throws LoaderException
     */
    public function load(): void;
}