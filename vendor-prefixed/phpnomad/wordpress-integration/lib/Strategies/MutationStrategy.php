<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Integrations\WordPress\Strategies;

use Siren\Vendor\PHPNomad\Mutator\Interfaces\MutationStrategy as MutationStrategyInterface;

class MutationStrategy implements MutationStrategyInterface
{
    public function attach(callable $mutatorGetter, string $action): void
    {
        add_filter($action, fn(...$args) => $mutatorGetter()->mutate(...$args), 10, PHP_INT_MAX);
    }
}