<?php

namespace Siren\Recipes\Service\Providers;

use Siren\Recipes\Core\Events\RecipeApplyRequested;
use Siren\Recipes\Core\Interfaces\RecipeOwnTriggers;

/**
 * Where an org has no events of its own, a recipe's are skipped. Each still
 * counts as handled, so the import's progress reaches its total.
 */
final class NoRecipeOwnTriggers implements RecipeOwnTriggers
{
    public function apply(RecipeApplyRequested $event): void
    {
        if (!$event->isInBatch('customEvents')) {
            return;
        }

        foreach ($event->getPayload()->getCustomEvents() as $entry) {
            $event->reportProgress('customEvents', 1);
        }
    }
}
