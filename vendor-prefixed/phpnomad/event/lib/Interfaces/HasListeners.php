<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Events\Interfaces;

interface HasListeners
{
    /**
     * Gets the listeners, and the associated handlers for that listener.
     *
     * @return array<class-string<Event>, class-string<CanHandle>[]|class-string<CanHandle>>
     */
    public function getListeners(): array;
}