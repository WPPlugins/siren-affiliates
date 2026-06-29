<?php

namespace Siren\Incentives\Core\Handlers\Validations;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Validations\IsGreaterThan;
use Siren\Vendor\PHPNomad\Rest\Validations\IsNumeric;
use Siren\Incentives\Core\Events\IncentiveValidationsInitiated;

/**
 * @implements CanHandle<IncentiveValidationsInitiated>
 */
class RegisterSaleFixedPerProductValidations implements CanHandle
{
    private const INCENTIVE_CLASS = 'Siren\Essentials\Core\Incentives\Service\IncentiveTypes\SaleFixedPerProduct';

    public function handle(Event $event): void
    {
        // Skip if the Essentials tier isn't loaded
        if (!class_exists(self::INCENTIVE_CLASS)) {
            return;
        }

        $incentiveClass = self::INCENTIVE_CLASS;
        if($event->getActionType() === ActionTypes::Create && $event->getIncentiveType() === $incentiveClass::getId()){
            $event
                ->addValidationSet('payoutPerProduct', (new ValidationSet())
                    ->setRequired()
                    ->addValidation(fn() => new IsNumeric())
                    ->addValidation(fn() => new IsGreaterThan(0)));
        }
    }
}