<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Console\Interfaces;

interface ConsoleStrategy
{
    /**
     * @param callable(): Command $commandGetter
     * @return mixed
     */
    public function registerCommand(callable $commandGetter);
}