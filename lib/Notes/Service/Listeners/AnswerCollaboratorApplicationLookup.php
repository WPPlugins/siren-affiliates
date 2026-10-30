<?php

namespace Siren\Notes\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Events\CollaboratorApplicationLookup;
use Siren\Collaborators\Core\Events\CollaboratorSubmissionComplete;
use Siren\Notes\Core\Datastores\Note\Interfaces\NoteDatastore;

/**
 * Answers whether a collaborator applied from the note every signup leaves
 * ({@see CreateNoteForCollaboratorSubmissionComplete}): Siren's own form,
 * Siren Cloud's application forms, Gravity Forms, Ninja Forms and a connected
 * site's forms all leave one. A collaborator the org created has none.
 *
 * @implements CanHandle<CollaboratorApplicationLookup>
 */
class AnswerCollaboratorApplicationLookup implements CanHandle
{
    public function __construct(
        protected NoteDatastore $notes,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param CollaboratorApplicationLookup $event
     */
    public function handle(Event $event): void
    {
        if ($event->hasApplied()) {
            return;
        }

        try {
            $notes = $this->notes->andWhere([
                ['column' => 'creationSource', 'operator' => '=', 'value' => 'collaborator'],
                ['column' => 'creationSourceId', 'operator' => '=', 'value' => $event->collaboratorId],
                ['column' => 'content', 'operator' => '=', 'value' => CollaboratorSubmissionComplete::getId()],
            ], 1);
        } catch (DatastoreErrorException $e) {
            // Without the answer the decline goes unannounced, which is the
            // safe side for someone who may never have applied.
            $this->logger->logException($e);

            return;
        }

        if ($notes !== []) {
            $event->markApplied();
        }
    }
}
