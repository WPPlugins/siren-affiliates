<?php

namespace Siren\Customers\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Customers\Core\Events\CustomerDataErased;
use Siren\Notes\Core\Services\NoteCreateService;
use Throwable;

/**
 * Tells each collaborator's activity that a shopper linked to them was erased.
 *
 * The note links only the collaborator. The shopper is gone, and the note
 * doesn't say who they were.
 *
 * @implements CanHandle<CustomerDataErased>
 */
class CreateNoteForErasedCustomerLinks implements CanHandle
{
    public function __construct(
        protected NoteCreateService $notes,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param CustomerDataErased $event
     */
    public function handle(Event $event): void
    {
        foreach ($event->getUnlinkedCollaboratorIds() as $collaboratorId) {
            try {
                $this->notes->createNote(
                    RegisterCustomerNoteBlueprints::CUSTOMER_ERASED_UNLINKED,
                    'collaborator',
                    $collaboratorId,
                    [['sourceId' => $collaboratorId, 'sourceType' => 'collaborator']]
                );
            } catch (Throwable $e) {
                $this->logger->error('Could not write the note for a collaborator whose customer was erased.', ['collaboratorId' => $collaboratorId, 'error' => get_class($e)]);
            }
        }
    }
}
