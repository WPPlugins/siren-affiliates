<?php
/**
 * @license proprietary
 *
 * Modified by Alex Standiford on 30-October-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Console\Interfaces;

interface Command
{
    public function getSignature(): string;

    public function getDescription(): string;

    public function handle(Input $input): int;
}
