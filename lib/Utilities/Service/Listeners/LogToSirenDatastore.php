<?php

namespace Siren\Utilities\Service\Listeners;

use Siren\Vendor\PHPNomad\Core\Events\ItemLogged;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Utilities\Service\Services\UtilitiesLogService;

/**
 * Writes every {@see ItemLogged} event to the Siren log table so the
 * Utilities → Logs tab has a structured, queryable history regardless of
 * whether WooCommerce (and its File log handler) is active.
 *
 * Coexists with {@see \Siren\WordPress\Extensions\WooCommerce\Listeners\LogToWooCommerceLogger}:
 * both listeners can run side-by-side so WP installs keep the familiar
 * WC log viewer path while the Siren UI reads from the structured table.
 *
 * Failure to record is deliberately silent: logging must not itself
 * throw up the stack, and writing "I failed to write a log" into the
 * log stream would cause an infinite recursion.
 *
 * @implements CanHandle<ItemLogged>
 */
class LogToSirenDatastore implements CanHandle
{
    public function __construct(
        protected UtilitiesLogService $logs,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof ItemLogged) {
            return;
        }

        try {
            $this->logs->record(
                $event->getSeverity(),
                $event->getMessage(),
                $event->getContext()
            );
        } catch (\Throwable $e) {
            // Swallowed on purpose. See class docblock.
        }
    }
}
