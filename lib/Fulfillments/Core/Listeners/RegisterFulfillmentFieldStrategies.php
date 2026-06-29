<?php

namespace Siren\Fulfillments\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fields\Core\Events\FieldStrategyRegistryInitiated;
use Siren\Fields\Core\Strategies\CollectionStrategy;
use Siren\Fields\Core\Strategies\TemporalStrategy;

/**
 * Declares JSON-output strategies for Fulfillment response fields.
 *
 * @implements CanHandle<FieldStrategyRegistryInitiated>
 */
class RegisterFulfillmentFieldStrategies implements CanHandle
{
    /**
     * @param FieldStrategyRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->add('dateCreated', TemporalStrategy::class);
        $event->add('dateModified', TemporalStrategy::class);

        $event->add('payouts', CollectionStrategy::class);
    }
}
