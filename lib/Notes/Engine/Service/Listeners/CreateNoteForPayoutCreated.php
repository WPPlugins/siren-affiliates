<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Fulfillments\Core\Events\PayoutCreated;
use Siren\Notes\Core\Services\NoteCreateService;

/**
 * Creates a note when a payout is created.
 *
 * Captures the payout, the collaborator receiving the payout, and the parent
 * fulfillment as note sources.
 *
 * @see \Siren\Fulfillments\Core\Events\PayoutCreated
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForPayoutCreated implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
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

        try {
            $this->noteCreateService->createNote(
                'payout_created',
                'payout',
                $payout->getId(),
                $sources
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
