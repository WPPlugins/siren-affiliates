<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Events\Interfaces;

/**
 * @template T of Event
 */
interface CanHandle
{
    /**
     * Listen for events.
     *
     * @param T $event
     * @return void
     */
    public function handle(Event $event): void;
}