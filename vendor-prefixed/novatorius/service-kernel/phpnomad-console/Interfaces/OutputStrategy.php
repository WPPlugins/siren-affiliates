<?php
/**
 * @license proprietary
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Console\Interfaces;

interface OutputStrategy
{
    public function writeln(string $message): static;

    public function info(string $message): static;

    public function success(string $message): static;

    public function warning(string $message): static;

    public function error(string $message): static;

    public function newline(): static;

    public function table(array $rows, array $headers = []): static;
}
