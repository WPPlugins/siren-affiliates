<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Fulfillments\Core\Events\FulfillmentStatusChanged;
use Siren\Notes\Core\Services\NoteCreateService;

/**
 * Creates a note when a fulfillment's status changes.
 *
 * Captures the fulfillment as the note source. The new status value is recorded
 * via the blueprint key so it can be rendered contextually.
 *
 * @see \Siren\Fulfillments\Core\Events\FulfillmentStatusChanged
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForFulfillmentStatusChanged implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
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

        $sources = [
            ['sourceId' => $fulfillment->getId(), 'sourceType' => 'fulfillment'],
        ];

        try {
            $this->noteCreateService->createNote(
                'fulfillment_status_changed',
                'fulfillment',
                $fulfillment->getId(),
                $sources
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
