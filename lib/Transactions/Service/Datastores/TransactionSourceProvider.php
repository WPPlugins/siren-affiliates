<?php

namespace Siren\Transactions\Service\Datastores;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Transactions\Core\Events\TransactionSourceRegistryInitiated;
use Siren\Transactions\Core\Models\TransactionSource;
use Siren\Transactions\Service\Registries\TransactionSourceRegistry;

class TransactionSourceProvider
{
    protected TransactionSourceRegistry $registry;
    private bool $registryInitiated = false;
    protected EventStrategy $events;

    public function __construct(TransactionSourceRegistry $registry, EventStrategy $events)
    {
        $this->registry = $registry;
        $this->events = $events;
    }

    /**
     * Sets up the transaction source registry.
     *
     * @return $this
     */
    private function initRegistry()
    {
        if (!$this->registryInitiated) {
            $this->events->broadcast(new TransactionSourceRegistryInitiated($this->registry));
            $this->registryInitiated = true;
        }

        return $this;
    }

    /**
     * Retrieves a transaction source by its identifier.
     *
     * @param string $id The unique source type identifier.
     * @return TransactionSource|null The transaction source, or null if not found.
     */
    public function getTransactionSourceFromId(string $id): ?TransactionSource
    {
        return $this->initRegistry()->registry->get($id);
    }

    /**
     * Retrieves all registered transaction sources from the registry.
     *
     * @return TransactionSource[] An array of all registered transaction source instances.
     */
    public function getTransactionSources(): array
    {
        return $this->initRegistry()->registry->getAll();
    }
}
