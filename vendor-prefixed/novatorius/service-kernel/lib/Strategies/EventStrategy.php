<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Kernel\Strategies;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy as EventStrategyInterface;

class EventStrategy implements EventStrategyInterface
{
    protected array $listeners = [];

    public function broadcast(Event $event): void
    {
        $eventClass = get_class($event);

        if (!isset($this->listeners[$eventClass])) {
            return;
        }

        $listeners = $this->listeners[$eventClass];
        usort($listeners, fn($a, $b) => ($a['priority'] ?? 10) <=> ($b['priority'] ?? 10));

        foreach ($listeners as $listener) {
            call_user_func($listener['callback'], $event);
        }
    }

    public function attach(string $event, callable $action, ?int $priority = null): void
    {
        if (!isset($this->listeners[$event])) {
            $this->listeners[$event] = [];
        }

        $this->listeners[$event][] = [
            'callback' => $action,
            'priority' => $priority ?? 10
        ];
    }

    public function detach(string $event, callable $action, ?int $priority = null): void
    {
        if (!isset($this->listeners[$event])) {
            return;
        }

        $this->listeners[$event] = array_filter(
            $this->listeners[$event],
            fn($listener) => $listener['callback'] !== $action
        );
    }
}
