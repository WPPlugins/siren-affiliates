<?php

namespace Siren\Products\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Recipes\Service\Events\RecipeValidationRequested;

/**
 * Says this site applies a recipe's `products`, since it keeps product
 * records of its own. A site that reads its records from Siren Cloud loads
 * none of this, so the recipe validator refuses the stanza there instead of
 * leaving it out.
 *
 * @implements CanHandle<RecipeValidationRequested>
 */
class HandleRecipeProducts implements CanHandle
{
    /**
     * @param RecipeValidationRequested $event
     */
    public function handle(Event $event): void
    {
        $event->handles('products');
    }
}
