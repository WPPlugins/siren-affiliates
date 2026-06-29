<?php

namespace Siren\Incentives\Core\Handlers;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Incentives\Core\Events\IncentiveRegistryInitiated;
use Siren\Incentives\Core\Events\IncentiveResolverRegistryInitiated;
use Siren\Incentives\Service\IncentiveResolvers\NewestBindingWins;
use Siren\Incentives\Service\IncentiveResolvers\OldestBindingWins;

/**
 * @implements CanHandle<IncentiveResolverRegistryInitiated>
 */
class RegisterCoreIncentiveResolvers implements CanHandle
{
    public function handle(Event $event): void
    {
        $event->addStrategy(NewestBindingWins::class);
        $event->addStrategy(OldestBindingWins::class);
    }
}