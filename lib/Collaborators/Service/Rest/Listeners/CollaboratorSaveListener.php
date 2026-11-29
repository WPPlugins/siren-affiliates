<?php

namespace Siren\Collaborators\Service\Rest\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Service\Rest\Events\CollaboratorActionEvent;

/**
 * The base of every listener that writes a collaborator's record from the
 * fields of the request that raised a {@see CollaboratorActionEvent}, such
 * as the programs, distributors and groups they are in, or their tracking
 * code.
 *
 * Several routes raise that event: the collaborator create and update
 * routes, and also the bulk route, the list read, the delete route and an
 * application decline. Only create and update validate those fields, check
 * the plan and stand for "save this collaborator". A listener that read the
 * fields from any of the others would write whatever a caller put in them.
 * A read would write, and the bulk route's `activate` would bind lists it
 * never checked.
 *
 * So this class answers once, in a final handle(), whether the event is a
 * single save ({@see CollaboratorActionEvent::isSingleSave()}), and only
 * then hands it to save(). A listener extends this class instead of
 * implementing {@see CanHandle} itself, and cannot skip the check.
 *
 * @implements CanHandle<CollaboratorActionEvent>
 */
abstract class CollaboratorSaveListener implements CanHandle
{
    /**
     * Passes on only a collaborator create or update.
     *
     * @param CollaboratorActionEvent $event
     */
    final public function handle(Event $event): void
    {
        if (!$event->isSingleSave()) {
            return;
        }

        $this->save($event);
    }

    /**
     * Writes what the create or update request asks of this listener.
     */
    abstract protected function save(CollaboratorActionEvent $event): void;
}
