<?php

namespace Siren\Products\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Jobs\Core\Events\JobExecutorRegistryInitiated;
use Siren\Products\Service\Executors\ProductImportJobExecutor;

/**
 * Registers the product import with the job system.
 *
 * @implements CanHandle<JobExecutorRegistryInitiated>
 */
class RegisterProductJobExecutors implements CanHandle
{
    /**
     * @param JobExecutorRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addExecutor(ProductImportJobExecutor::class);
    }
}
