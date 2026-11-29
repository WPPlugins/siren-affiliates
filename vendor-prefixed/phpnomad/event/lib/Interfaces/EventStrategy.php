<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Events\Interfaces;
interface EventStrategy
{
    public function broadcast(Event $event): void;

    public function attach(string $event, callable $action, ?int $priority = null): void;

    public function detach(string $event, callable $action, ?int $priority = null): void;
}