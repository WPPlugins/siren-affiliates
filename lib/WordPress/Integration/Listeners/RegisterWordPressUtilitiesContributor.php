<?php

namespace Siren\WordPress\Integration\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Utilities\Core\Events\UtilitiesInfoRequested;
use Siren\WordPress\Integration\Services\WordPressUtilitiesContributor;

/**
 * Appends WordPress-specific debug info (WP version, active plugins,
 * permalink structure, debug flags) to every utilities-info request.
 *
 * @implements CanHandle<UtilitiesInfoRequested>
 */
class RegisterWordPressUtilitiesContributor implements CanHandle
{
    public function __construct(
        protected WordPressUtilitiesContributor $contributor,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof UtilitiesInfoRequested) {
            return;
        }
        $event->addContributor($this->contributor);
    }
}
