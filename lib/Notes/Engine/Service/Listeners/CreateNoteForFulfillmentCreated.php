<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Fulfillments\Core\Events\FulfillmentCreated;
use Siren\Notes\Core\Services\NoteCreateService;

/**
 * Creates a note when a fulfillment is created.
 *
 * Captures the fulfillment as the sole note source.
 *
 * @see \Siren\Fulfillments\Core\Events\FulfillmentCreated
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForFulfillmentCreated implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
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

        try {
            $this->noteCreateService->createNote(
                'fulfillment_created',
                'fulfillment',
                $fulfillment->getId(),
                $sources
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
