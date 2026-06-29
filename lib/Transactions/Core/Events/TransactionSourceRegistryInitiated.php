<?php

namespace Siren\Transactions\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Transactions\Core\Models\TransactionSource;
use Siren\Transactions\Service\Registries\TransactionSourceRegistry;

class TransactionSourceRegistryInitiated implements Event
{
    protected TransactionSourceRegistry $registry;

    public function __construct(TransactionSourceRegistry $registry)
    {
        $this->registry = $registry;
    }

    /**
     * Removes a transaction source from the registry by its unique identifier.
     *
     * @param string $id The unique identifier of the transaction source to delete.
     * @return void
     * @see TransactionSourceRegistryInitiated::addTransactionSource()
     * @see TransactionSourceRegistry
     */
    public function deleteTransactionSource(string $id): void
    {
        $this->registry->delete($id);
    }

    /**
     * Registers a transaction source in the registry.
     *
     * @param string $id The unique identifier for the transaction source (e.g., 'wc_order').
     * @param callable(): TransactionSource $resolver The callable that creates and returns the TransactionSource instance.
     * @return void
     */
    public function addTransactionSource(string $id, callable $resolver): void
    {
        $this->registry->set($id, $resolver);
    }

    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'transaction_source_registry_initiated';
    }
}
