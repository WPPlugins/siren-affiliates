<?php

namespace Siren\Opportunities\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Utilities\Core\Events\RepairActionsRequested;
use Siren\Opportunities\Service\Repairs\PurgeStaleOpportunitiesRepair;

/**
 * Contributes Opportunity-specific repair actions to the Utilities panel.
 *
 * @implements CanHandle<RepairActionsRequested>
 */
class RegisterOpportunityRepairActions implements CanHandle
{
    public function handle(Event $event): void
    {
        assert($event instanceof RepairActionsRequested);
        $event->addAction(PurgeStaleOpportunitiesRepair::class);
    }
}
