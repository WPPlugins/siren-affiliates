<?php

namespace Siren\Recipes\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Jobs\Core\Events\JobExecutorRegistryInitiated;
use Siren\Recipes\Service\Executors\RecipeImportJobExecutor;

/**
 * Registers the recipe-import executor class with the Jobs framework.
 *
 * @implements CanHandle<JobExecutorRegistryInitiated>
 */
class RegisterRecipeImportJobExecutor implements CanHandle
{
    public function handle(Event $event): void
    {
        assert($event instanceof JobExecutorRegistryInitiated);
        $event->addExecutor(RecipeImportJobExecutor::class);
    }
}
