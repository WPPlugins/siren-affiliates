<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Fulfillments\Core\Events\FulfillmentCreated;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Notes\Service\Support\ActingMember;

/**
 * Creates a note when a fulfillment is created.
 *
 * Links the fulfillment, and the member who generated payouts by hand when
 * the event names one. An automatic run reads as the system's.
 *
 * @see \Siren\Fulfillments\Core\Events\FulfillmentCreated
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForFulfillmentCreated implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected ActingMember $member,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Handles the FulfillmentCreated event by creating a note with the fulfillment as source.
     *
     * @param FulfillmentCreated $event
     * @return void
     */
    public function handle(Event $event): void
    {
        $fulfillment = $event->getFulfillment();

        $sources = [
            ['sourceId' => $fulfillment->getId(), 'sourceType' => 'fulfillment'],
        ];

        // The member who generated payouts by hand, carried by the event. An
        // automatic run carries none and the note reads as the system's.
        $actorId = $event->getActor()?->id;

        try {
            $this->noteCreateService->createNote(
                'fulfillment_created',
                'fulfillment',
                $fulfillment->getId(),
                [...$sources, ...$this->member->sourcesForId($actorId)],
                $this->member->detailsForId($actorId)
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
