<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Mutator\Interfaces;

interface Mutator
{
    /**
     * Mutates using the provided arguments.
     *
     * @return void
     */
    public function mutate(): void;
}