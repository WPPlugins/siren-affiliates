<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Mutator\Interfaces;

interface MutatorHandler
{
    /**
     * Mutates using the provided arguments.
     *
     * @return mixed
     */
    public function mutate(...$args);
}