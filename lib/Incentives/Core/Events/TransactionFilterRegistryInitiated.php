<?php

namespace Siren\Incentives\Core\Events;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Incentives\Core\Interfaces\Incentive;
use Siren\Incentives\Service\Registries\TransactionCompilerRegistry;

class TransactionFilterRegistryInitiated implements Event
{
    protected TransactionCompilerRegistry $registry;
    protected InstanceProvider $provider;

    public function __construct(TransactionCompilerRegistry $registry, InstanceProvider $provider)
    {
        $this->registry = $registry;
        $this->provider = $provider;
    }

    public function deleteStrategy(string $id)
    {
        $this->registry->delete($id);
    }

    /**
     * Registers a transaction filter strategy class in the registry, making it available for dependency injection.
     *
     * @param class-string<Incentive> $strategyClass The fully qualified class name of the filter strategy to register.
     * @return void
     * @see TransactionCompilerRegistry
     */
    public function addStrategy(string $strategyClass): void
    {
        $this->registry->set($strategyClass::getId(), fn() => $this->provider->get($strategyClass));
    }

    public static function getId(): string
    {
        return 'transaction_compiler_registry_initiated';
    }
}