<?php

namespace Siren\Transactions\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Extensions\Service\Services\ExtensionRegistryService;
use Siren\Transactions\Core\Events\TransactionSourceRegistryInitiated;
use Siren\Transactions\Core\Interfaces\HasTransactionSources;
use Siren\Transactions\Core\Models\TransactionSource;

/**
 * Registers transaction sources declared by active extensions.
 *
 * Each transaction-producing integration declares its own source identifiers
 * by implementing HasTransactionSources. This listener discovers those extensions
 * and registers their sources into the registry.
 *
 * @see TransactionSourceRegistryInitiated
 * @see HasTransactionSources
 * @see ExtensionRegistryService
 */
class RegisterTransactionSources implements CanHandle
{
    protected ExtensionRegistryService $extensionRegistryService;

    public function __construct(ExtensionRegistryService $extensionRegistryService)
    {
        $this->extensionRegistryService = $extensionRegistryService;
    }

    /**
     * Registers transaction sources for each active extension that implements HasTransactionSources.
     *
     * @param Event $event The TransactionSourceRegistryInitiated event.
     * @return void
     * @see HasTransactionSources::getTransactionSources()
     * @see ExtensionRegistryService::getExtensions()
     */
    public function handle(Event $event): void
    {
        foreach ($this->extensionRegistryService->getExtensions() as $extension) {
            if (!$extension->getIsActive() || !($extension instanceof HasTransactionSources)) {
                continue;
            }

            foreach ($extension->getTransactionSources() as $sourceId => $sourceName) {
                $event->addTransactionSource($sourceId, fn() => new TransactionSource($sourceId, $sourceName));
            }
        }
    }
}
