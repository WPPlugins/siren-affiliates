<?php

namespace Siren\Products\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Products\Core\Kinds\ProductRecordKind;
use Siren\StoreRecords\Core\Events\StoreRecordKindRegistryInitiated;

/**
 * Adds products to the kinds of store records Siren keeps, so the shared
 * suggestion, merge and capability services work on them.
 *
 * @implements CanHandle<StoreRecordKindRegistryInitiated>
 */
class RegisterProductRecordKind implements CanHandle
{
    public function __construct(protected ProductRecordKind $kind)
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
