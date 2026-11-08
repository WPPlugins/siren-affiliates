<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Fulfillments\Core\Events\PayoutPaid;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Notes\Service\Support\ActingMember;

/**
 * Creates a note when a payout is marked as paid.
 *
 * Captures the payout and the collaborator who received payment as note sources,
 * and the member who marked it paid. A payout the engine settles names the system.
 *
 * @see \Siren\Fulfillments\Core\Events\PayoutPaid
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForPayoutPaid implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected ActingMember $member,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Handles the PayoutPaid event by creating a note with payout and collaborator sources.
     *
     * @param PayoutPaid $event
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

        $sources = [...$sources, ...$this->member->sourcesForId($event->getActorId())];

        try {
            $this->noteCreateService->createNote(
                'payout_paid',
                'payout',
                $payout->getId(),
                $sources,
                $this->member->detailsForId($event->getActorId())
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
