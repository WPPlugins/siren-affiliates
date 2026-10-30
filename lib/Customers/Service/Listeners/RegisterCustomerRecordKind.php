<?php

namespace Siren\Customers\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Customers\Core\Kinds\CustomerRecordKind;
use Siren\StoreRecords\Core\Events\StoreRecordKindRegistryInitiated;

/**
 * Adds customers to the kinds of store records Siren keeps.
 *
 * @implements CanHandle<StoreRecordKindRegistryInitiated>
 */
class RegisterCustomerRecordKind implements CanHandle
{
    public function __construct(protected CustomerRecordKind $kind)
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
