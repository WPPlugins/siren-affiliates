<?php

namespace Siren\Coupons\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fields\Core\Events\FieldStrategyRegistryInitiated;
use Siren\Fields\Core\Strategies\CollectionStrategy;

/**
 * Renders a collaborator's `coupons` field as a list.
 *
 * @implements CanHandle<FieldStrategyRegistryInitiated>
 */
class RegisterCouponFieldStrategies implements CanHandle
{
    /**
     * @param FieldStrategyRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->add('coupons', CollectionStrategy::class);
    }
}
