<?php

namespace Siren\Obligations\Engine\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Conversions\Core\Events\ConversionsAwarded;
use Siren\Conversions\Core\Events\RenewedConversionsAwarded;
use Siren\Obligations\Engine\Service\Listeners\CreateObligationForConversion;
use Siren\Obligations\Engine\Service\Listeners\CreateObligationForRenewedConversion;
use Siren\Obligations\Engine\Service\Listeners\HoldForeignCurrencyRewards;
use Siren\Transactions\Core\Events\RevenueLinesSelected;

/**
 * The Obligations engine's Service half: the listeners and handlers that do its
 * engine work.
 */
final class Initializer implements HasListeners
{
    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        return [
            ConversionsAwarded::class => CreateObligationForConversion::class,
            RenewedConversionsAwarded::class => CreateObligationForRenewedConversion::class,
            // A reward paid on lines in a currency the program does not pay
            // in waits for an admin's review.
            RevenueLinesSelected::class => HoldForeignCurrencyRewards::class,
        ];
    }
}
