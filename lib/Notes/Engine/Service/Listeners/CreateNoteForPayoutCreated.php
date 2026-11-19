<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Fulfillments\Core\Events\PayoutCreated;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Notes\Service\Support\ActingMember;

/**
 * Creates a note when a payout is created.
 *
 * Captures the payout, the collaborator receiving the payout, and the parent
 * fulfillment as note sources, and the member who generated payouts by hand
 * when the event names one. An automatic run reads as the system's.
 *
 * @see \Siren\Fulfillments\Core\Events\PayoutCreated
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForPayoutCreated implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected ActingMember $member,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Handles the PayoutCreated event by creating a note with payout, collaborator, and fulfillment sources.
     *
     * @param PayoutCreated $event
     * @return void
     */
    public function handle(Event $event): void
    {
        $payout = $event->getPayout();

        $sources = [
            ['sourceId' => $payout->getId(), 'sourceType' => 'payout'],
            ['sourceId' => $payout->getCollaboratorId(), 'sourceType' => 'collaborator'],
            ['sourceId' => $payout->getFulfillmentId(), 'sourceType' => 'fulfillment'],
        ];

        // The member who generated payouts by hand, carried by the event. An
        // automatic run carries none and the note reads as the system's.
        $actorId = $event->getActor()?->id;

        try {
            $this->noteCreateService->createNote(
                'payout_created',
                'payout',
                $payout->getId(),
                [...$sources, ...$this->member->sourcesForId($actorId)],
                $this->member->detailsForId($actorId)
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
