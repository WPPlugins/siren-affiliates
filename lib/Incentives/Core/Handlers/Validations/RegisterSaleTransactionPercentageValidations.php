<?php

namespace Siren\Incentives\Core\Handlers\Validations;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Incentives\Core\Events\IncentiveValidationsInitiated;
use Siren\Incentives\Service\IncentiveTypes\SaleTransactionPercentage;

/**
 * @implements CanHandle<IncentiveValidationsInitiated>
 */
class RegisterSaleTransactionPercentageValidations implements CanHandle
{
    public function handle(Event $event): void
    {
        if($event->getActionType() === ActionTypes::Create && $event->getIncentiveType() === SaleTransactionPercentage::getId()){
            $event
                // Required for this incentive type. Its range is checked for
                // every program request, on create and on update.
                // @see \Siren\Programs\Service\Rest\Services\ValidatesProgramFields
                ->addValidationSet('transactionPercent', (new ValidationSet())->setRequired());
        }
    }
}