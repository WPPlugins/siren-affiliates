<?php

namespace Siren\Transactions\Core;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Facade\Interfaces\HasFacades;
use Siren\Fields\Core\Events\FieldStrategyRegistryInitiated;
use Siren\Transactions\Core\Events\TransactionResolverRegistryInitiated;
use Siren\Transactions\Core\Facades\Transactions;
use Siren\Transactions\Core\Listeners\RegisterCoreTransactionResolvers;
use Siren\Transactions\Core\Listeners\RegisterTransactionFieldStrategies;

class Initializer implements HasFacades, HasListeners
{
    public function getFacades(): array
    {
        return [
            Transactions::instance()
        ];
    }

    public function getListeners(): array
    {
        return [
            TransactionResolverRegistryInitiated::class => RegisterCoreTransactionResolvers::class,
            FieldStrategyRegistryInitiated::class => RegisterTransactionFieldStrategies::class,
        ];
    }
}
