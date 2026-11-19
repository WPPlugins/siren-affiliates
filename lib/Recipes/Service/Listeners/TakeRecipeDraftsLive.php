<?php

namespace Siren\Recipes\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Recipes\Core\Events\RecipeApplyRequested;
use Siren\Recipes\Service\Services\RecipeDraftGoLive;

/**
 * Takes each program the import drafted live once the import has written
 * everything, where it is now ready. See RecipeDraftGoLive.
 *
 * It runs on the finalize pass, so a job asks once, after every stanza. A
 * single broadcast runs every stanza in one pass, and the group listeners
 * of later initializers run after this one, so CreateRecipeCollaboratorGroups
 * also asks for each program it binds.
 *
 * @implements CanHandle<Event>
 */
class TakeRecipeDraftsLive implements CanHandle
{
    public function __construct(
        protected RecipeDraftGoLive $goLive
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof RecipeApplyRequested || !$event->isInBatch('finalize')) {
            return;
        }

        $this->goLive->takeAllLive($event);
    }
}
