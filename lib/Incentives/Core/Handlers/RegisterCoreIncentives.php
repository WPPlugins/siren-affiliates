<?php

namespace Siren\Incentives\Core\Handlers;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Incentives\Core\Events\IncentiveRegistryInitiated;
use Siren\Incentives\Service\IncentiveTypes\SaleFixedPerTransaction;
use Siren\Incentives\Service\IncentiveTypes\SaleTransactionPercentage;

/**
 * @implements CanHandle<IncentiveRegistryInitiated>
 */
class RegisterCoreIncentives implements CanHandle
{
    public function handle(Event $event): void
    {
        $event->addStrategy(SaleFixedPerTransaction::class);
        $event->addStrategy(SaleTransactionPercentage::class);
    }
}