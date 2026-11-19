<?php

namespace Siren\Recipes\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Recipes\Core\Events\RecipeApplyRequested;
use Siren\Recipes\Core\Interfaces\RecipeOwnTriggers;

/**
 * Handles the recipe's events of the org's own, before its programs and
 * distributors. Every platform registers it. What it does comes from the
 * platform's {@see RecipeOwnTriggers}, so a platform without such events
 * never builds the services that make them.
 *
 * @implements CanHandle<RecipeApplyRequested>
 */
class ApplyRecipeOwnTriggers implements CanHandle
{
    public function __construct(protected RecipeOwnTriggers $ownTriggers)
    {
    }

    /**
     * @param RecipeApplyRequested $event
     */
    public function handle(Event $event): void
    {
        $this->ownTriggers->apply($event);
    }
}
