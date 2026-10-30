<?php

namespace Siren\Coupons\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Coupons\Core\Kinds\CouponRecordKind;
use Siren\StoreRecords\Core\Events\StoreRecordKindRegistryInitiated;

/**
 * Adds coupons to the kinds of store records Siren keeps.
 *
 * @implements CanHandle<StoreRecordKindRegistryInitiated>
 */
class RegisterCouponRecordKind implements CanHandle
{
    public function __construct(protected CouponRecordKind $kind)
    {
    }

    /**
     * @param StoreRecordKindRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addKind($this->kind);
    }
}
