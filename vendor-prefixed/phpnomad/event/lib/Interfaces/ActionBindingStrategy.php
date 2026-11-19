<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Events\Interfaces;

interface ActionBindingStrategy
{
    public function bindAction(string $eventClass, string $actionToBind, ?callable $transformer = null);
}