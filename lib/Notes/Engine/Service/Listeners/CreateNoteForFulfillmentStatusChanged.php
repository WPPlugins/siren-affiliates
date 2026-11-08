<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Fulfillments\Core\Events\FulfillmentStatusChanged;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Notes\Core\Support\StatusChange;
use Siren\Notes\Service\Support\ActingMember;

/**
 * Creates a note when a fulfillment's status changes.
 *
 * Captures the fulfillment as the note source. The status before and after are
 * stored with the note, since the fulfillment's own status moves on after this
 * change, with the member who changed it, or the system when the engine
 * completed it.
 *
 * @see \Siren\Fulfillments\Core\Events\FulfillmentStatusChanged
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForFulfillmentStatusChanged implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected ActingMember $member,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Handles the FulfillmentStatusChanged event by creating a note with the fulfillment as source.
     *
     * @param FulfillmentStatusChanged $event
     * @return void
     */
    public function handle(Event $event): void
    {
        $fulfillment = $event->getFulfillment();
        $change = new StatusChange($event->getNewStatus(), $event->getPreviousStatus());

        // An update that left the status as it was has nothing to note.
        if (!$change->isChange()) {
            return;
        }

        $sources = [
            ['sourceId' => $fulfillment->getId(), 'sourceType' => 'fulfillment'],
        ];

        try {
            $this->noteCreateService->createNote(
                'fulfillment_status_changed',
                'fulfillment',
                $fulfillment->getId(),
                [...$sources, ...$this->member->sourcesForId($event->getActorId())],
                $change->details() + $this->member->detailsForId($event->getActorId())
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
