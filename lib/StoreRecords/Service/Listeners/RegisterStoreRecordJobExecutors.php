<?php

namespace Siren\StoreRecords\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Jobs\Core\Events\JobExecutorRegistryInitiated;
use Siren\StoreRecords\Service\Executors\MergeSuggestionBackfillJobExecutor;

/**
 * Registers the merge suggestion backfill with the jobs framework.
 *
 * @implements CanHandle<JobExecutorRegistryInitiated>
 */
class RegisterStoreRecordJobExecutors implements CanHandle
{
    /**
     * @param JobExecutorRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addExecutor(MergeSuggestionBackfillJobExecutor::class);
    }
}
