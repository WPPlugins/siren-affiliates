<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */
namespace Siren\Vendor\PHPNomad\Mutator\Interfaces;

interface MutationStrategy
{
    /**
     * @param callable():MutatorHandler $mutatorGetter
     * @param string $action
     * @return void
     */
    public function attach(callable $mutatorGetter, string $action): void;
}