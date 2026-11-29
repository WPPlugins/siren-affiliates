<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Kernel\Strategies;

use Siren\Vendor\PHPNomad\Events\Interfaces\ActionBindingStrategy as ActionBindingStrategyInterface;

class ActionBindingStrategy implements ActionBindingStrategyInterface
{
    protected array $bindings = [];

    public function bindAction(string $eventClass, string $actionToBind, ?callable $transformer = null)
    {
        $this->bindings[$eventClass][] = [
            'action' => $actionToBind,
            'transformer' => $transformer
        ];
    }
}
