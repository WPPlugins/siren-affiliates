<?php

namespace Siren\Incentives\Core\Handlers\Validations;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Validations\IsGreaterThan;
use Siren\Vendor\PHPNomad\Rest\Validations\IsNumeric;
use Siren\Incentives\Core\Events\IncentiveValidationsInitiated;
use Siren\Incentives\Service\IncentiveTypes\SaleFixedPerTransaction;

/**
 * @implements CanHandle<IncentiveValidationsInitiated>
 */
class RegisterSaleFixedPerTransactionValidations implements CanHandle
{
    public function handle(Event $event): void
    {
        if($event->getActionType() === ActionTypes::Create && $event->getIncentiveType() === SaleFixedPerTransaction::getId()){
            $event
                ->addValidationSet('payoutPerTransaction', (new ValidationSet())
                    ->setRequired()
                    ->addValidation(fn() => new IsNumeric())
                    ->addValidation(fn() => new IsGreaterThan(0)));
        }
    }
}