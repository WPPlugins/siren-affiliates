<?php
/**
 * @license proprietary
 *
 * Modified by Alex Standiford on 30-October-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Console\Interfaces;

interface ConsoleStrategy
{
    public function registerCommand(callable $commandGetter): void;

    public function getCommands(): array;

    public function dispatch(array $argv, OutputStrategy $output): int;
}
