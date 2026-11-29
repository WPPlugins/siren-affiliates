<?php

namespace Siren\Programs\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Programs\Core\Events\SaleRuleRegistryInitiated;
use Siren\Programs\Core\SaleRules\LeaveOutOtherCollaboratorsPurchases;
use Siren\Programs\Core\SaleRules\LeaveOutOwnPurchases;

/**
 * Registers the sale rules every edition ships.
 *
 * @implements CanHandle<SaleRuleRegistryInitiated>
 */
class RegisterCoreSaleRules implements CanHandle
{
    public function __construct(
        protected LeaveOutOwnPurchases $leaveOutOwnPurchases,
        protected LeaveOutOtherCollaboratorsPurchases $leaveOutOtherCollaboratorsPurchases
    ) {
    }

    public function handle(Event $event): void
    {
        $event->addRule($this->leaveOutOwnPurchases);
        $event->addRule($this->leaveOutOtherCollaboratorsPurchases);
    }
}
