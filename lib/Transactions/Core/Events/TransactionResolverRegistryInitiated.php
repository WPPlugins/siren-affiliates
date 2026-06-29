<?php

namespace Siren\Transactions\Core\Events;

use Siren\Vendor\PHPNomad\Framework\Abstracts\FieldResolverRegistryInitiatedEvent;

class TransactionResolverRegistryInitiated extends FieldResolverRegistryInitiatedEvent
{
    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'transaction_resolver_registry_initiated';
    }
}
