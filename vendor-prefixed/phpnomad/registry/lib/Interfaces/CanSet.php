<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Registry\Interfaces;

interface CanSet
{
    /**
     * @param string $id
     * @param callable(): object $value
     * @return void
     */
    public function set(string $id, callable $value);
}