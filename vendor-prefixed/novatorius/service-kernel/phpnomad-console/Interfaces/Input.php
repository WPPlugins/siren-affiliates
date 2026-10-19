<?php
/**
 * @license proprietary
 *
 * Modified by Alex Standiford on 18-October-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Console\Interfaces;

interface Input
{
    public function getParam(string $name, mixed $default = null): mixed;

    public function hasParam(string $name): bool;

    public function setParam(string $name, mixed $value): static;

    public function removeParam(string $name): static;

    public function getParams(): array;

    public function replaceParams(array $params): static;
}
