<?php

namespace Siren\Fulfillments\Engine\Core;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Fulfillments\Core\Events\PayoutPaid;
use Siren\Fulfillments\Engine\Core\Listeners\CompleteFulfillmentWhenAllPayoutsPaid;

/**
 * The Fulfillments engine's Core half: the listeners and handlers that do its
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
            PayoutPaid::class => CompleteFulfillmentWhenAllPayoutsPaid::class,
        ];
    }
}
