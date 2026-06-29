<?php

namespace Siren\WordPress\Integration\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Utilities\Core\Events\RepairActionsRequested;
use Siren\WordPress\Integration\Repairs\InstallMissingTablesRepair;

/**
 * Registers the WordPress-tier repair actions onto the Utilities repair
 * registry.
 *
 * Lives at the platform tier because the repair itself depends on
 * {@see \Siren\Application\Application}, which is a WordPress-specific
 * entrypoint.
 *
 * @implements CanHandle<RepairActionsRequested>
 */
class RegisterWordPressRepairActions implements CanHandle
{
    public function handle(Event $event): void
    {
        assert($event instanceof RepairActionsRequested);
        $event->addAction(InstallMissingTablesRepair::class);
    }
}
