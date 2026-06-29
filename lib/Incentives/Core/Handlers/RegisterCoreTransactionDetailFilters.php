<?php

namespace Siren\Incentives\Core\Handlers;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Incentives\Core\Events\TransactionFilterRegistryInitiated;
use Siren\Incentives\Service\TransactionDetailFilters\IncludeDiscounts;
use Siren\Incentives\Service\TransactionDetailFilters\IncludeFees;
use Siren\Incentives\Service\TransactionDetailFilters\IncludeLineItems;
use Siren\Incentives\Service\TransactionDetailFilters\IncludeShipping;
use Siren\Incentives\Service\TransactionDetailFilters\IncludeTaxes;

/**
 * @implements CanHandle<TransactionFilterRegistryInitiated>
 */
class RegisterCoreTransactionDetailFilters implements CanHandle
{
    public function handle(Event $event): void
    {
        $event->addStrategy(IncludeDiscounts::class);
        $event->addStrategy(IncludeFees::class);
        $event->addStrategy(IncludeLineItems::class);
        $event->addStrategy(IncludeShipping::class);
        $event->addStrategy(IncludeTaxes::class);
    }
}