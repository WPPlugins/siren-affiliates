<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Events\Interfaces;

interface ActionBindingStrategy
{
    public function bindAction(string $eventClass, string $actionToBind, ?callable $transformer = null);
}